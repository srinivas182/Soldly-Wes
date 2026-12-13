<?php

namespace App\Domain\Listing\Review;

use App\Domain\Ai\WordingChecks;
use App\Domain\Compliance\ComplianceChecklist;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Models\Listing;
use App\Domain\Valuation\Models\PriceEstimate;
use App\Support\Brand;

/**
 * Automatic pre-checks shown to the approver next to each listing. None of them blocks a
 * submission; they point the approver at what to look at. AI wording checks join these with the
 * AI Listing Studio (Sprint 3).
 */
class ListingChecks
{
    public function __construct(private readonly WordingChecks $wording) {}

    public const MIN_PHOTOS = 5;

    /** How far the asking price may sit from the estimate before it is flagged. */
    public const PRICE_GAP = 0.25;

    /**
     * @return list<array{key: string, label: string, passed: bool, detail: string|null}>
     */
    public function run(Listing $listing): array
    {
        return [
            $this->details($listing),
            $this->photos($listing),
            $this->price($listing),
            $this->duplicate($listing),
            $this->disclosure($listing),
            $this->contactDetails($listing),
            $this->wording($listing),
        ];
    }

    /**
     * Problems with the text that stop a seller's change to a live listing being published, as
     * plain sentences (Sprint 26.4). Empty when the text is fine.
     *
     * @return list<string>
     */
    public function textProblems(Listing $listing): array
    {
        $problems = [];
        $contact = $this->contactDetails($listing);
        if (! $contact['passed']) {
            $problems[] = 'Take out the contact details ('.strtolower(substr((string) $contact['detail'], 7)).'). Buyers reach you through '.Brand::name().', so your own details stay private.';
        }
        $wording = $this->wording($listing);
        if (! $wording['passed']) {
            $problems[] = 'Change the wording buyers cannot check or that could be unfair: '.substr((string) $wording['detail'], 7).'.';
        }

        return $problems;
    }

    /**
     * The details every listing needs before it can go live (also used at payment, Sprint 26.2).
     *
     * @return array{key: string, label: string, passed: bool, detail: string|null}
     */
    public function details(Listing $listing): array
    {
        $missing = array_keys(array_filter([
            'headline' => blank($listing->headline),
            'description' => mb_strlen(trim((string) $listing->description)) < 80,
            'street address' => blank($listing->street_name),
            'price guide' => $listing->listing_type === ListingType::Rental ? $listing->rent_per_week === null : (blank($listing->price_display) && $listing->price_min === null),
            'bedrooms' => $listing->bedrooms === null && $listing->category === PropertyCategory::Residential,
            'business type' => $listing->category === PropertyCategory::Business && blank($listing->business_details['business_type'] ?? null),
            'land size' => in_array($listing->category, [PropertyCategory::Land, PropertyCategory::Rural], true) && $listing->land_area === null,
        ]));

        return $this->result('details', 'Required details', $missing === [], $missing === [] ? null : 'Missing: '.implode(', ', $missing));
    }

    /**
     * @return array{key: string, label: string, passed: bool, detail: string|null}
     */
    private function photos(Listing $listing): array
    {
        $count = $listing->media()->where('type', MediaType::Photo->value)->count();

        return $this->result('photos', 'Photos', $count >= self::MIN_PHOTOS, $count >= self::MIN_PHOTOS ? null : "{$count} photos; at least ".self::MIN_PHOTOS.' recommended');
    }

    /**
     * @return array{key: string, label: string, passed: bool, detail: string|null}
     */
    private function price(Listing $listing): array
    {
        $estimateId = $listing->getAttribute('price_estimate_id');
        $estimate = is_numeric($estimateId) ? PriceEstimate::query()->whereKey((int) $estimateId)->first() : null;
        $asking = $listing->price_min !== null ? ($listing->price_min + ($listing->price_max ?? $listing->price_min)) / 2 : null;

        if ($estimate === null || $estimate->low === null || $estimate->high === null || $asking === null) {
            return $this->result('price', 'Price guide against estimate', true, 'No estimate to compare with');
        }

        $mid = ($estimate->low + $estimate->high) / 2;
        $gap = $mid > 0 ? abs($asking - $mid) / $mid : 0;

        return $this->result('price', 'Price guide against estimate', $gap <= self::PRICE_GAP, $gap <= self::PRICE_GAP
            ? null
            : sprintf('Asking about $%s; estimate $%s to $%s (%d%% apart)', number_format($asking), number_format($estimate->low), number_format($estimate->high), (int) round($gap * 100)));
    }

    /**
     * @return array{key: string, label: string, passed: bool, detail: string|null}
     */
    private function duplicate(Listing $listing): array
    {
        if (blank($listing->street_name)) {
            return $this->result('duplicate', 'Address not already listed', true, null);
        }

        $other = Listing::acrossAgencies()
            ->whereKeyNot($listing->id)
            ->whereIn('status', [ListingStatus::Active->value, ListingStatus::UnderOffer->value, ListingStatus::PendingApproval->value])
            ->where('street_number', $listing->street_number)
            ->whereRaw('lower(street_name) = ?', [mb_strtolower((string) $listing->street_name)])
            ->where('postcode', $listing->postcode)
            ->when($listing->unit_number !== null, fn ($q) => $q->where('unit_number', $listing->unit_number), fn ($q) => $q->whereNull('unit_number'))
            ->first();

        return $this->result('duplicate', 'Address not already listed', $other === null, $other === null ? null : 'Also listed: '.$other->displayAddress().' ('.$other->status->label().')');
    }

    /**
     * @return array{key: string, label: string, passed: bool, detail: string|null}
     */
    private function disclosure(Listing $listing): array
    {
        $checklist = app(ComplianceChecklist::class);
        $live = $checklist->blocking($listing, 'live');
        $signing = $checklist->blocking($listing, 'signing');
        if ($live === [] && $signing === []) {
            return $this->result('disclosure', 'State documents', true, null);
        }

        $detail = $live !== [] ? 'Needed before it goes live: '.ComplianceChecklist::describe($live) : '';
        $detail .= $signing !== [] ? ($detail !== '' ? ' ' : '').'Needed before a buyer signs: '.ComplianceChecklist::describe($signing) : '';

        return $this->result('disclosure', 'State documents ('.$listing->state.')', false, $detail);
    }

    /**
     * Private sale listings must keep enquiries on the platform: no phone numbers, emails or links in the text.
     *
     * @return array{key: string, label: string, passed: bool, detail: string|null}
     */
    private function contactDetails(Listing $listing): array
    {
        $text = $listing->headline.' '.$listing->description;
        $found = array_keys(array_filter([
            'phone number' => preg_match('/(?:\+?61|\b0)[\s\-]?[2-478](?:[\s\-]?\d){8}\b/', $text) === 1,
            'email address' => preg_match('/[\w.+\-]+@[\w\-]+\.[\w.\-]+/', $text) === 1,
            'web link' => preg_match('/\b(?:https?:\/\/|www\.)\S+/i', $text) === 1,
        ]));

        return $this->result('contact', 'No contact details in the text', $found === [], $found === [] ? null : 'Found: '.implode(', ', $found));
    }

    /**
     * Claims buyers cannot check, wording about who should live there, and price wording.
     *
     * @return array{key: string, label: string, passed: bool, detail: string|null}
     */
    private function wording(Listing $listing): array
    {
        $issues = array_filter(
            $this->wording->check($listing->headline.' '.$listing->description, $listing),
            fn (array $i) => $i['key'] !== 'contact', // reported by its own check
        );
        $found = array_map(fn (array $i) => '"'.$i['found'].'"', $issues);

        return $this->result('wording', 'Fair, factual wording', $issues === [], $issues === [] ? null : 'Check: '.implode(', ', $found));
    }

    /**
     * @return array{key: string, label: string, passed: bool, detail: string|null}
     */
    private function result(string $key, string $label, bool $passed, ?string $detail): array
    {
        return ['key' => $key, 'label' => $label, 'passed' => $passed, 'detail' => $detail];
    }
}
