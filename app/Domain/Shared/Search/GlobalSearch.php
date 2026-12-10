<?php

namespace App\Domain\Shared\Search;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Contact\Models\Contact;
use App\Domain\Inbox\InboxAccess;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inspection\InspectionAccess;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Models\Listing;
use App\Domain\Offer\Models\Offer;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Search from anywhere in the back office (Sprint 14.7): listings by address, people by name, email
 * or phone (with or without spaces, 04… or +614…), prospects, conversations and offers. Only what
 * the person's area and role may open is returned, and every result links somewhere they can open.
 */
class GlobalSearch
{
    public const AREAS = ['agency', 'agent', 'seller'];

    private const PER_GROUP = 8;

    public function __construct(private readonly InspectionAccess $listings, private readonly InboxAccess $inbox, private readonly CurrentAgency $current) {}

    /**
     * @return list<array{group: string, items: list<array{label: string, detail: string|null, href: string}>}>
     */
    public function search(User $user, string $area, string $q): array
    {
        $q = trim(preg_replace('/\s+/', ' ', $q) ?? '');
        if (mb_strlen($q) < 2) {
            return [];
        }
        $like = '%'.addcslashes(mb_strtolower($q), '%_\\').'%';
        $digits = self::phoneDigits($q);
        $listings = $this->listings->listings($user, $area);
        $listingIds = (clone $listings)->pluck('id');

        $groups = [
            'Listings' => (clone $listings)
                ->where(fn (Builder $w) => $w->whereRaw("lower(concat_ws(' ', unit_number, street_number, street_name, suburb_name, postcode)) like ?", [$like])
                    ->orWhereRaw("lower(concat_ws(' ', street_number, street_name)) like ?", [$like])->orWhereRaw('lower(headline) like ?', [$like]))
                ->orderByDesc('updated_at')->limit(self::PER_GROUP)->get()
                ->map(fn (Listing $l) => ['label' => $l->displayAddress(), 'detail' => $l->status->label(), 'href' => self::listingUrl($area, $l)])->all(),
            'Conversations' => $this->inbox->query($user, $area)->with('contact', 'listing')
                ->whereHas('contact', fn (Builder $c) => $this->matchPerson($c, $like, $digits))
                ->latest('last_message_at')->limit(self::PER_GROUP)->get()
                ->map(fn (Conversation $c) => ['label' => $c->contact?->displayName() ?? 'Buyer', 'detail' => $c->listing?->displayAddress() ?? 'General enquiry', 'href' => "/{$area}/inbox/{$c->id}"])->all(),
            'Offers' => Offer::query()->withoutGlobalScopes()->with(['contact', 'listing', 'current'])->whereIn('listing_id', $listingIds)
                ->where(fn (Builder $o) => $o->whereHas('contact', fn (Builder $c) => $this->matchPerson($c, $like, $digits))
                    ->orWhereHas('listing', fn (Builder $l) => $l->whereRaw("lower(concat_ws(' ', street_number, street_name, suburb_name)) like ?", [$like])))
                ->latest('id')->limit(self::PER_GROUP)->get()
                ->map(fn (Offer $o) => ['label' => ($o->contact?->displayName() ?? 'Buyer').($o->current !== null ? ': $'.number_format(intdiv((int) $o->current->price_cents, 100)) : ''),
                    'detail' => ($o->listing?->displayAddress() ?? '').' · '.$o->statusLabel(), 'href' => "/{$area}/offers/".($o->listing->public_id ?? '')])->all(),
        ];
        if ($area !== 'seller') {
            $deals = PipelineDeal::query()->where('agency_id', (int) $this->current->id());
            if ($area === 'agent' || $this->current->role() === AgencyRole::Agent) {
                $deals->where('agent_id', $user->id);
            }
            $groups['Prospects'] = $deals->where(fn (Builder $d) => $d->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(address) like ?', [$like])
                ->orWhereRaw('lower(email) like ?', [$like])->when($digits !== null, fn ($w) => $w->orWhereRaw("regexp_replace(coalesce(phone, ''), '[^0-9]', '', 'g') like ?", ['%'.$digits.'%'])))
                ->latest('updated_at')->limit(self::PER_GROUP)->get()
                ->map(fn (PipelineDeal $d) => ['label' => $d->name, 'detail' => $d->address.' · '.(PipelineDeal::STAGES[$d->stage] ?? $d->stage), 'href' => "/{$area}/pipeline/{$d->id}"])->all();
        }
        if ($area === 'agency') {
            $groups['Contacts'] = Contact::query()->where('agency_id', (int) $this->current->id())->whereNull('merged_into_id')
                ->where(fn (Builder $c) => $this->matchPerson($c, $like, $digits))->orderBy('name')->limit(self::PER_GROUP)->get()
                ->map(fn (Contact $c) => ['label' => $c->displayName(), 'detail' => implode(' · ', array_filter([$c->email, $c->mobile])), 'href' => "/agency/contacts/{$c->id}"])->all();
        }

        $out = [];
        foreach (['Listings', 'Contacts', 'Prospects', 'Conversations', 'Offers'] as $name) {
            if (($groups[$name] ?? []) !== []) {
                $out[] = ['group' => $name, 'items' => array_values($groups[$name])];
            }
        }

        return $out;
    }

    /** Where a listing opens for each area. Agents work on a listing from its offers page. */
    public static function listingUrl(string $area, Listing $listing): string
    {
        return match ($area) {
            'agent' => "/agent/offers/{$listing->public_id}",
            default => "/{$area}/listings/{$listing->public_id}/edit",
        };
    }

    /** Digits of a phone number as stored after +61, or null when the text isn't a phone number. */
    public static function phoneDigits(string $q): ?string
    {
        $digits = preg_replace('/\D/', '', $q) ?? '';
        if (strlen($digits) < 4 || preg_match('/[a-z]/i', $q) === 1) {
            return null;
        }

        return Str::startsWith($digits, '61') ? substr($digits, 2) : ltrim($digits, '0');
    }

    /** @param  Builder<Contact>  $c */
    private function matchPerson(Builder $c, string $like, ?string $digits): void
    {
        $c->where(fn (Builder $w) => $w->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(email) like ?', [$like])
            ->when($digits !== null && $digits !== '', fn ($p) => $p->orWhereRaw("regexp_replace(coalesce(mobile, ''), '[^0-9]', '', 'g') like ?", ['%'.$digits.'%'])));
    }
}
