<?php

namespace App\Domain\Trust;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Trust\Models\TrustReport;
use Illuminate\Support\Str;

/**
 * The same home listed twice by different sellers or agencies (Sprint 17.5): a common scam (a
 * copied listing with the scammer's contact) or a mistake. It goes to SoldSolo's trust team, which
 * decides; nothing is taken down automatically.
 */
class DuplicateListings
{
    public const STATUSES = [ListingStatus::PendingApproval, ListingStatus::Active, ListingStatus::UnderOffer];

    public static function key(Listing $listing): string
    {
        $part = fn (?string $s) => Str::lower(trim((string) preg_replace('/[^a-z0-9]+/i', ' ', (string) $s)));
        $street = preg_replace('/\b(street|st|road|rd|avenue|ave|court|ct|place|pl|drive|dr|lane|ln|crescent|cres|parade|pde|terrace|tce|highway|hwy)\b/', '', $part($listing->street_name));

        return implode('|', [$part($listing->unit_number), $part($listing->street_number), trim((string) preg_replace('/\s+/', ' ', (string) $street)), $part($listing->suburb_name), Str::upper((string) $listing->state)]);
    }

    /** Check one listing; returns the report when it's a new duplicate. */
    public function check(Listing $listing): ?TrustReport
    {
        if (blank($listing->street_number) || blank($listing->street_name) || ! in_array($listing->status, self::STATUSES, true)) {
            return null;
        }
        $key = self::key($listing);
        $others = Listing::acrossAgencies()->whereKeyNot($listing->id)->where('listing_type', $listing->listing_type->value)
            ->whereIn('status', array_map(fn (ListingStatus $s) => $s->value, self::STATUSES))
            ->where('postcode', $listing->postcode)->where('street_number', $listing->street_number)->get()
            ->filter(fn (Listing $o) => self::key($o) === $key && ! $this->sameOwner($listing, $o));
        if ($others->isEmpty()) {
            return null;
        }
        $ids = $others->pluck('id')->push($listing->id)->sort()->values()->all();
        $existing = TrustReport::query()->where('kind', 'duplicate_listing')->whereIn('status', ['open', 'dismissed'])->whereIn('listing_id', $ids)->get()
            ->first(fn (TrustReport $r) => array_values((array) ($r->evidence['listing_ids'] ?? [])) === $ids);
        if ($existing !== null) {
            return null;
        }

        return TrustReport::query()->create([
            'kind' => 'duplicate_listing', 'subject_type' => 'listing', 'subject_id' => $listing->id, 'listing_id' => $listing->id, 'reason' => 'duplicate',
            'details' => 'The same address is listed by '.($others->count() + 1).' different sellers or agencies.',
            'evidence' => ['listing_ids' => $ids, 'address' => $listing->displayAddress(), 'listings' => $others->push($listing)->map(fn (Listing $l) => [
                'id' => $l->public_id, 'status' => $l->status->value, 'by' => $l->agency_id !== null ? 'agency '.$l->agency_id : 'private seller '.$l->seller_id,
                'listed_at' => $l->listed_at?->toDateString(),
            ])->values()->all()],
        ]);
    }

    /** Check every live listing (hourly, to catch imports and portal feeds too). */
    public function scan(): int
    {
        $n = 0;
        Listing::acrossAgencies()->whereIn('status', array_map(fn (ListingStatus $s) => $s->value, self::STATUSES))->lazyById(500)
            ->each(function (Listing $l) use (&$n): void {
                $n += $this->check($l) !== null ? 1 : 0;
            });

        return $n;
    }

    private function sameOwner(Listing $a, Listing $b): bool
    {
        return ($a->seller_id !== null && $a->seller_id === $b->seller_id) || ($a->seller_id === null && $b->seller_id === null && $a->agency_id !== null && $a->agency_id === $b->agency_id);
    }
}
