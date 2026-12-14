<?php

namespace App\Domain\Crm;

use App\Domain\Agent\Models\Task;
use App\Domain\Contact\Contacts;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Phone;
use App\Domain\Crm\Models\CrmConnection;
use App\Domain\Crm\Models\CrmLink;
use App\Domain\Crm\Models\CrmUserLink;
use App\Domain\Leads\Models\PipelineActivity;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Models\Listing;
use App\Domain\Syndication\Reaxml\ReaxmlExporter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * SoldSolo's records in the shared field names of CrmRecord, and back (Sprint 14.1).
 */
class CrmMapper
{
    /** Fields compared and merged for each record type. Notes are only ever added. */
    public const FIELDS = [
        'contact' => ['name', 'email', 'mobile', 'kind', 'opted_out', 'owner'],
        'listing' => ['listing_type', 'property_type', 'unit_number', 'street_number', 'street_name', 'suburb_name', 'state', 'postcode', 'headline', 'description',
            'price_min', 'price_max', 'price_display', 'bedrooms', 'bathrooms', 'car_spaces', 'land_area', 'status', 'owner'],
        'deal' => ['name', 'email', 'phone', 'address', 'stage', 'expected_price', 'owner', 'contact'],
        'task' => ['title', 'due_at', 'done', 'owner', 'about_type', 'about'],
    ];

    /** Fields a CRM may change on a listing that is already published in SoldSolo. */
    public const LIVE_LISTING_FIELDS = ['headline', 'description', 'price_min', 'price_max', 'price_display', 'bedrooms', 'bathrooms', 'car_spaces', 'land_area'];

    public function __construct(private readonly Contacts $contacts) {}

    public function find(string $type, int $id): ?Model
    {
        return match ($type) {
            'contact' => Contact::query()->find($id),
            'listing' => Listing::acrossAgencies()->find($id),
            'deal' => PipelineDeal::query()->withoutGlobalScopes()->find($id),
            'note' => PipelineActivity::query()->find($id),
            'task' => Task::query()->find($id),
            default => null,
        };
    }

    /** @return array<string, mixed> */
    public function values(CrmConnection $c, string $type, Model $model): array
    {
        if ($model instanceof Contact) {
            return [
                'name' => $model->name, 'email' => $model->email !== null ? strtolower($model->email) : null, 'mobile' => $model->mobile,
                'kind' => $model->kind, 'opted_out' => $model->opted_out_at !== null, 'owner' => $this->remoteUser($c, $model->agent_id),
            ];
        }
        if ($model instanceof Listing) {
            return [
                'listing_type' => $model->listing_type->value, 'property_type' => $model->property_type, 'unit_number' => $model->unit_number,
                'street_number' => $model->street_number, 'street_name' => $model->street_name, 'suburb_name' => $model->suburb_name, 'state' => $model->state,
                'postcode' => $model->postcode, 'headline' => $model->headline, 'description' => $model->description,
                'price_min' => $model->price_min, 'price_max' => $model->price_max, 'price_display' => $model->price_display,
                'bedrooms' => $model->bedrooms, 'bathrooms' => $model->bathrooms, 'car_spaces' => $model->car_spaces,
                'land_area' => $model->land_area !== null ? (float) $model->land_area : null,
                'status' => self::status($model->status), 'owner' => $this->remoteUser($c, $model->lead_agent_id),
            ];
        }
        if ($model instanceof PipelineDeal) {
            return [
                'name' => $model->name, 'email' => $model->email, 'phone' => $model->phone, 'address' => $model->address, 'stage' => $model->stage,
                'expected_price' => $model->expected_price, 'owner' => $this->remoteUser($c, $model->agent_id),
                'contact' => $model->contact_id !== null ? $this->remoteId($c, 'contact', $model->contact_id) : null,
            ];
        }
        if ($model instanceof Task) {
            return [
                'title' => $model->title, 'due_at' => $model->due_at?->toIso8601String(), 'done' => $model->done_at !== null, 'owner' => $this->remoteUser($c, $model->user_id),
                'about_type' => $model->about_type, 'about' => $model->about_type !== null ? $this->remoteId($c, $model->about_type, $model->about_id) : null,
            ];
        }
        if ($model instanceof PipelineActivity) {
            return ['about_type' => 'deal', 'about' => $this->remoteId($c, 'deal', $model->pipeline_deal_id), 'body' => $model->body, 'kind' => $model->kind, 'at' => $model->happened_at->toIso8601String()];
        }

        return [];
    }

    /**
     * Writes CRM values onto a SoldSolo record (a new one when $model is null) and saves it.
     *
     * @param  array<string, mixed>  $values  only the fields to change
     */
    public function write(CrmConnection $c, string $type, ?Model $model, array $values): ?Model
    {
        if ($type === 'contact') {
            $contact = $model instanceof Contact ? $model : new Contact(['agency_id' => $c->agency_id, 'source' => 'crm', 'kind' => 'buyer']);
            $optOut = (bool) ($values['opted_out'] ?? false);
            unset($values['opted_out']);
            foreach (['name', 'email', 'kind'] as $f) {
                if (array_key_exists($f, $values)) {
                    $contact->{$f} = $f === 'kind' && ! array_key_exists((string) $values[$f], Contact::KINDS) ? 'other' : $values[$f];
                }
            }
            if (array_key_exists('mobile', $values)) {
                $contact->mobile = Phone::normalise(is_string($values['mobile']) ? $values['mobile'] : null);
            }
            if (array_key_exists('owner', $values)) {
                $contact->agent_id = $this->localUser($c, $values['owner']) ?? $contact->agent_id; // the agent who looks after them (Sprint 33.1), not a private seller's own contact
            }
            $contact->external_updated_at = now();
            $contact->save();
            if ($optOut && $contact->opted_out_at === null) {
                $this->contacts->optOut($contact);
            }

            return $contact;
        }
        if ($type === 'listing') {
            $listing = $model instanceof Listing ? $model : null;
            if ($listing === null) {
                $listing = new Listing(['agency_id' => $c->agency_id, 'source' => 'crm', 'listing_type' => ListingType::Sale, 'category' => PropertyCategory::Residential, 'property_type' => 'house']);
                $listing->status = ListingStatus::Draft;
            }
            $published = $listing->exists && $listing->status !== ListingStatus::Draft;
            foreach ($values as $field => $value) {
                if ($published && ! in_array($field, self::LIVE_LISTING_FIELDS, true)) {
                    continue; // address, type and status of a published listing are changed in SoldSolo
                }
                match ($field) {
                    'status', 'listing_type' => null,
                    'owner' => $listing->lead_agent_id = $this->localUser($c, $value) ?? $listing->lead_agent_id,
                    'property_type' => $listing->property_type = array_key_exists((string) $value, ReaxmlExporter::CATEGORIES) ? (string) $value : 'house',
                    default => $listing->{$field} = $value,
                };
            }
            if (in_array($listing->property_type, ['residential_land'], true)) {
                $listing->category = PropertyCategory::Land;
            }
            $listing->save();

            return $listing;
        }
        if ($type === 'task') {
            $task = $model instanceof Task ? $model : new Task(['agency_id' => $c->agency_id, 'source' => 'crm', 'repeat' => 'none', 'user_id' => $c->connected_by]);
            foreach ($values as $field => $value) {
                match ($field) {
                    'title' => $task->title = mb_substr((string) $value, 0, 200),
                    'due_at' => $task->due_at = $value !== null && $value !== '' ? Carbon::parse((string) $value)->utc() : null,
                    'done' => $task->done_at = $value ? ($task->done_at ?? now()) : null,
                    'owner' => $task->user_id = $this->localUser($c, $value) ?? $task->user_id,
                    default => null,
                };
            }
            $type = (string) ($values['about_type'] ?? $task->about_type ?? '');
            if (isset($values['about']) && $type !== '') {
                $task->about_type = $type;
                $task->about_id = $this->localId($c, $type, (string) $values['about']);
            }
            if ((int) ($task->getAttribute('user_id') ?? 0) === 0 || $task->title === '') {
                return null; // nobody in SoldSolo to give it to
            }
            $task->save();

            return $task;
        }
        if ($type === 'deal') {
            $deal = $model instanceof PipelineDeal ? $model : new PipelineDeal(['agency_id' => $c->agency_id, 'source' => 'crm', 'stage' => 'new']);
            foreach ($values as $field => $value) {
                match ($field) {
                    'owner' => $deal->agent_id = $this->localUser($c, $value) ?? $deal->agent_id,
                    'contact' => $deal->contact_id = $value !== null ? $this->localId($c, 'contact', (string) $value) : null,
                    'stage' => $deal->stage = array_key_exists((string) $value, PipelineDeal::STAGES) ? (string) $value : $deal->stage,
                    default => $deal->{$field} = $value,
                };
            }
            $deal->save();

            return $deal;
        }

        return null;
    }

    public static function status(ListingStatus $status): string
    {
        return match ($status) {
            ListingStatus::Active => 'active',
            ListingStatus::UnderOffer => 'under_offer',
            ListingStatus::Sold, ListingStatus::Leased => 'sold',
            ListingStatus::Withdrawn, ListingStatus::Archived => 'withdrawn',
            ListingStatus::OffMarket => 'off_market',
            default => 'draft',
        };
    }

    public function remoteId(CrmConnection $c, string $type, ?int $localId): ?string
    {
        if ($localId === null) {
            return null;
        }
        $id = CrmLink::query()->where('crm_connection_id', $c->id)->where('local_type', $type)->where('local_id', $localId)->value('remote_id');

        return is_string($id) ? $id : null;
    }

    public function localId(CrmConnection $c, string $type, string $remoteId): ?int
    {
        $id = CrmLink::query()->where('crm_connection_id', $c->id)->where('remote_type', $type)->where('remote_id', $remoteId)->value('local_id');

        return $id !== null ? (int) $id : null;
    }

    private function remoteUser(CrmConnection $c, ?int $userId): ?string
    {
        if ($userId === null) {
            return null;
        }
        $id = CrmUserLink::query()->where('crm_connection_id', $c->id)->where('user_id', $userId)->value('remote_id');

        return is_string($id) ? $id : null;
    }

    public function localUser(CrmConnection $c, mixed $remoteId): ?int
    {
        if ($remoteId === null || $remoteId === '') {
            return null;
        }
        $id = CrmUserLink::query()->where('crm_connection_id', $c->id)->where('remote_id', (string) $remoteId)->value('user_id');

        return $id !== null ? (int) $id : null;
    }
}
