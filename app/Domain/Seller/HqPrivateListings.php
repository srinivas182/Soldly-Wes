<?php

namespace App\Domain\Seller;

use App\Domain\Enquiry\Enums\EnquiryStatus;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * HQ → Private selling → Live listings (Sprint 70.8, owner 30 Dec 2026): every private listing with how many buyer
 * leads it has had, how many are still waiting for the seller, inspection bookings and offers.
 */
class HqPrivateListings
{
    public const STATUSES = [ListingStatus::Active, ListingStatus::UnderOffer, ListingStatus::Sold, ListingStatus::Withdrawn];

    public function __construct(private readonly PublicListings $public) {}

    /** @return array<string, mixed> */
    public function list(string $q = '', string $status = ''): array
    {
        $query = Listing::acrossAgencies()->whereNull('agency_id')
            ->with('seller:id,name,email')
            ->whereIn('status', $status !== '' ? [$status] : array_map(fn (ListingStatus $s) => $s->value, self::STATUSES))
            ->when($q !== '', fn (Builder $w) => $w->where(fn (Builder $x) => $x->where('street_name', 'ilike', "%{$q}%")->orWhere('suburb_name', 'ilike', "%{$q}%")
                ->orWhere('postcode', $q)->orWhereHas('seller', fn (Builder $s) => $s->where('name', 'ilike', "%{$q}%")->orWhere('email', 'ilike', "%{$q}%"))))
            ->select('listings.*')
            ->selectSub(fn ($s) => $s->from('enquiries')->whereColumn('enquiries.listing_id', 'listings.id')->selectRaw('count(*)'), 'leads_count')
            ->selectSub(fn ($s) => $s->from('enquiries')->whereColumn('enquiries.listing_id', 'listings.id')->where('status', EnquiryStatus::New->value)->whereNull('first_replied_at')->selectRaw('count(*)'), 'waiting_count')
            ->selectSub(fn ($s) => $s->from('enquiries')->whereColumn('enquiries.listing_id', 'listings.id')->where('received_at', '>=', now()->subDays(7))->selectRaw('count(*)'), 'week_count')
            ->selectSub(fn ($s) => $s->from('inspection_bookings')->join('inspections', 'inspections.id', '=', 'inspection_bookings.inspection_id')
                ->whereColumn('inspections.listing_id', 'listings.id')->where('inspection_bookings.status', '!=', 'cancelled')->selectRaw('count(*)'), 'bookings_count')
            ->selectSub(fn ($s) => $s->from('offers')->whereColumn('offers.listing_id', 'listings.id')->selectRaw('count(*)'), 'offers_count')
            ->orderByDesc('leads_count')->latest('listed_at');

        return $query->paginate(25)->withQueryString()->through(fn (Listing $l) => [
            'id' => $l->id,
            'address' => $l->displayAddress(),
            'status' => $l->status->label(),
            'seller' => $l->seller?->name,
            'seller_id' => $l->seller_id,
            'listed' => $l->listed_at?->toIso8601String(),
            'leads' => (int) $l->getAttribute('leads_count'),
            'waiting' => (int) $l->getAttribute('waiting_count'),
            'this_week' => (int) $l->getAttribute('week_count'),
            'bookings' => (int) $l->getAttribute('bookings_count'),
            'offers' => (int) $l->getAttribute('offers_count'),
            'url' => in_array($l->status, PublicListings::VISIBLE, true) ? $this->public->absoluteUrl($l) : null,
        ])->toArray();
    }

    /**
     * Totals across live private listings, for the top of the page.
     *
     * @return array<string, int>
     */
    public function totals(): array
    {
        $ids = Listing::acrossAgencies()->whereNull('agency_id')->whereIn('status', [ListingStatus::Active->value, ListingStatus::UnderOffer->value])->pluck('id');

        return [
            'live' => $ids->count(),
            'leads' => DB::table('enquiries')->whereIn('listing_id', $ids)->count(),
            'week' => DB::table('enquiries')->whereIn('listing_id', $ids)->where('received_at', '>=', now()->subDays(7))->count(),
            'waiting' => DB::table('enquiries')->whereIn('listing_id', $ids)->where('status', EnquiryStatus::New->value)->whereNull('first_replied_at')->count(),
        ];
    }
}
