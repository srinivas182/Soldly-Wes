<?php

namespace App\Http\Controllers\Areas;

use App\Domain\Buyer\Invitations;
use App\Domain\Buyer\Matching\DemandCounter;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Geo\NearbySuburbs;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Buyer demand for an agency (Sprint 9.3): matched buyers by suburb and price band across the
 * agency's area, for prospecting; and each of the agency's homes with its demand and "send to
 * matched buyers". Counts only, never fewer than three, never identities.
 */
class AgencyDemandController extends Controller
{
    /** Price bands by the top of the buyer's budget. */
    private const BANDS = [
        'under_750' => [0, 750_000, 'Under $750k'],
        '750_1000' => [750_000, 1_000_000, '$750k to $1m'],
        '1000_1500' => [1_000_000, 1_500_000, '$1m to $1.5m'],
        '1500_2000' => [1_500_000, 2_000_000, '$1.5m to $2m'],
        'over_2000' => [2_000_000, PHP_INT_MAX, 'Over $2m'],
    ];

    public function __invoke(CurrentAgency $agency, NearbySuburbs $nearby, Invitations $invitations): Response
    {
        $agencyId = (int) $agency->id();
        $listings = Listing::query()->where('agency_id', $agencyId)->where('listing_type', ListingType::Sale->value)
            ->whereIn('status', [ListingStatus::Active->value, ListingStatus::Draft->value, ListingStatus::PendingApproval->value])
            ->latest('id')->limit(30)->get();

        $home = Suburb::query()->whereIn('id', Listing::query()->where('agency_id', $agencyId)->whereNotNull('suburb_id')->distinct()->pluck('suburb_id'))->get();
        $area = [];
        foreach ($home as $suburb) {
            array_push($area, ...$nearby->ids($suburb, (float) config('buyers.nearby_km', 5)));
        }

        return Inertia::render('areas/agency/demand', [
            'bands' => array_map(fn (array $b) => $b[2], self::BANDS),
            'suburbs' => $this->suburbs(array_values(array_unique($area))),
            'listings' => $listings->map(fn (Listing $l) => [
                'id' => $l->public_id,
                'address' => $l->displayAddress(),
                'status' => $l->status->label(),
                ...$invitations->panel($l),
            ])->values(),
            'threshold' => DemandCounter::THRESHOLD,
        ]);
    }

    /**
     * @param  list<int>  $suburbIds
     * @return list<array{name: string, total: int|null, bands: array<string, int|null>}>
     */
    private function suburbs(array $suburbIds): array
    {
        if ($suburbIds === []) {
            return [];
        }
        $rows = DB::table('buyer_search_suburb')
            ->join('buyer_searches', 'buyer_searches.id', '=', 'buyer_search_suburb.buyer_search_id')
            ->whereIn('buyer_search_suburb.suburb_id', $suburbIds)
            ->whereNotNull('buyer_searches.confirmed_at')->whereNull('buyer_searches.stopped_at')
            ->get(['buyer_search_suburb.suburb_id', 'buyer_searches.user_id', 'buyer_searches.max_price']);
        $show = fn (int $n) => $n >= DemandCounter::THRESHOLD ? $n : null;
        $names = Suburb::query()->whereIn('id', $suburbIds)->get()->keyBy('id');

        $out = [];
        foreach ($rows->groupBy('suburb_id') as $suburbId => $group) {
            $bands = [];
            foreach (self::BANDS as $key => [$min, $max]) { // a buyer with no top price counts in every band
                $bands[$key] = $show($group->filter(fn ($r) => $r->max_price === null || ((int) $r->max_price > $min && (int) $r->max_price <= $max))
                    ->pluck('user_id')->unique()->count());
            }
            $total = $group->pluck('user_id')->unique()->count();
            $suburb = $names->get((int) $suburbId);
            if ($suburb !== null) {
                $out[] = ['name' => $suburb->label(), 'total' => $show($total), 'bands' => $bands, 'sort' => $total];
            }
        }
        usort($out, fn ($a, $b) => $b['sort'] <=> $a['sort']);

        return array_map(fn ($r) => ['name' => $r['name'], 'total' => $r['total'], 'bands' => $r['bands']], $out);
    }
}
