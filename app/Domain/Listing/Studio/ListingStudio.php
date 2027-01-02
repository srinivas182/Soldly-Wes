<?php

namespace App\Domain\Listing\Studio;

use App\Domain\Ai\ListingWriter;
use App\Domain\Ai\WordingChecks;
use App\Domain\Copilot\Transcribe\Transcriber;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Media\Enhance\PhotoEnhancer;
use App\Domain\Listing\Media\PhotoCoach;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingStatusChanges;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Listing\Review\ListingChecks;
use App\Domain\Listing\Score\ListingScore;
use App\Domain\Seller\Portals\PortalExtras;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Sre\SrePackages;
use App\Domain\Syndication\PortalStatus;
use App\Domain\Voice\PrivateLines;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Saves the listing form. Called on every autosave with only the fields that changed, so
 * nothing is required here; what a listing needs before it goes live is shown in the review
 * step and checked by the approval pre-checks.
 */
class ListingStudio
{
    public function __construct(
        private readonly ListingSchema $schema,
        private readonly ListingChecks $checks,
        private readonly AuditLogger $audit,
        private readonly WordingChecks $wording,
        private readonly ListingWriter $writer,
        private readonly ListingScore $score,
        private readonly PhotoCoach $coach,
        private readonly PublicListings $public,
        private readonly ListingStatusChanges $statuses,
        private readonly PortalStatus $portals,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function save(Listing $listing, array $input, User $by): Listing
    {
        $data = [];
        foreach ($this->schema->keys($listing) as $key) {
            if (Arr::has($input, $key)) {
                $value = Arr::get($input, $key);
                Arr::set($data, $key, $value === '' ? null : $value);
            }
        }

        $rules = array_filter(
            $this->schema->rules(),
            fn (string $key) => Arr::has($data, str_ends_with($key, '.*') ? substr($key, 0, -2) : $key),
            ARRAY_FILTER_USE_KEY,
        );
        $validated = Validator::make($data, $rules)->validate();

        $min = array_key_exists('price_min', $validated) ? $validated['price_min'] : $listing->price_min;
        $max = array_key_exists('price_max', $validated) ? $validated['price_max'] : $listing->price_max;
        $mode = array_key_exists('price_mode', $validated) ? $validated['price_mode'] : $listing->price_mode;
        if ($mode === 'range' && $min !== null && $max !== null && (int) $min > (int) $max) {
            throw ValidationException::withMessages(['price_max' => 'The top of the range must be more than the bottom.']);
        }

        foreach (['lease_details', 'business_details'] as $json) {
            if (isset($validated[$json]) && is_array($validated[$json])) {
                $existing = $listing->getAttribute($json);
                $validated[$json] = array_merge(is_array($existing) ? $existing : [], $validated[$json]);
            }
        }

        $listing->fill($validated);

        if (array_key_exists('property_type', $validated)) {
            $listing->category = ListingSchema::categoryFor((string) $validated['property_type']);
        }
        if ($listing->price_mode !== 'range') {
            $listing->price_max = $listing->price_mode === 'exact' ? $listing->price_min : null;
        }
        if ($listing->listing_type === ListingType::Sale) {
            $listing->show_price = $listing->price_mode !== 'hidden';
            $listing->price_display = PriceRules::display($listing);
        }

        // Text the seller took from the AI writer is fingerprinted, so the approver can see what
        // was AI-written and whether the seller changed it afterwards.
        $assisted = $listing->ai_assisted ?? [];
        foreach (['headline', 'description'] as $field) {
            if (array_key_exists($field, $validated)) {
                if (in_array($field, (array) ($input['ai_fields'] ?? []), true)) {
                    $assisted[$field] = sha1((string) $validated[$field]);
                } elseif (blank($validated[$field])) {
                    unset($assisted[$field]);
                }
            }
        }
        $listing->ai_assisted = $assisted === [] ? null : $assisted;

        $changed = array_keys($listing->getDirty());
        $listing->save();
        if ($changed !== []) {
            $this->audit->log('listing.edited', $listing, [], ['fields' => $changed], $by);
        }

        return $listing;
    }

    /**
     * Everything the studio page needs about a listing.
     *
     * @return array<string, mixed>
     */
    public function state(Listing $listing): array
    {
        $values = [];
        foreach ($this->schema->keys($listing) as $key) {
            $value = data_get($listing, $key);
            $values[$key] = $value instanceof \BackedEnum ? $value->value : ($value instanceof \DateTimeInterface ? $value->format('Y-m-d\TH:i') : $value);
        }
        $values['features'] = $listing->features ?? [];

        return [
            'id' => $listing->public_id,
            'address' => $listing->displayAddress(),
            'category' => $listing->category->value,
            'listing_type' => $listing->listing_type->value,
            'status' => $listing->status->value,
            'status_label' => $listing->status->label(),
            'state' => $listing->state,
            'sections' => $this->schema->sections($listing),
            'values' => $values,
            'price_display' => $listing->price_display,
            'warnings' => PriceRules::warnings($listing),
            // Everything still needed before it can be sent for approval (Sprint 51.2), with the step to fix it.
            'missing' => $this->checks->stillNeededText($listing),
            'still_needed' => $this->checks->stillNeeded($listing),
            // Sprint 71.3: where a private seller's home is listed, and what each extra portal costs.
            'private_number' => app(PrivateLines::class)->panel($listing), // Sprint 71.5
            'portal_extras' => ($extras = app(PortalExtras::class))->applies($listing) ? [...$extras->choices($listing), 'pending' => $extras->pending($listing)] : null,
            'photos' => $listing->media()->where('type', MediaType::Photo->value)->count(),
            'photoCoach' => $this->coach->summary($listing),
            'enhance' => ($e = app(PhotoEnhancer::class))->available() ? $e->allowance($listing) : null, // Sprint 44.1
            'publicUrl' => in_array($listing->status, PublicListings::VISIBLE, true) ? $this->public->absoluteUrl($listing) : null, // Sprint 70.10
            'statusOptions' => $this->statuses->options($listing),
            'portals' => $this->portals->for($listing),
            'sre_packages' => app(SrePackages::class)->forListing($listing), // Sprint 31.2
            'has_package' => $listing->seller_package_id !== null,
            // The agency's own listing (no private seller): the agent or principal sends it for approval (Sprint 48.25).
            'agency_led' => $listing->seller_id === null && $listing->agency_id !== null,
            'score' => $this->score->store($listing, $this->score->for($listing)),
            'wording' => $this->wording->check($listing->headline."\n".$listing->description, $listing),
            'ai' => [
                'available' => $this->writer->available(),
                'used' => $this->writer->used($listing),
                'limit' => $this->writer->limit(),
                'suggestions' => $this->writer->suggestions($listing),
                'assisted' => self::assisted($listing),
                'tones' => ListingWriter::TONES,
                'changes' => ListingWriter::CHANGES,
                'voice' => app(Transcriber::class)->available(), // speak the listing (Sprint 44.2)
                'draft' => $this->writer->lastDraft($listing), // "Draft my listing with AI" (Sprint 74)
            ],
        ];
    }

    /**
     * Which text the AI wrote: "ai" (used as written) or "edited" (changed by a person since).
     *
     * @return array<string, string>
     */
    public static function assisted(Listing $listing): array
    {
        $out = [];
        foreach ($listing->ai_assisted ?? [] as $field => $hash) {
            $out[$field] = sha1((string) $listing->getAttribute($field)) === $hash ? 'ai' : 'edited';
        }

        return $out;
    }
}
