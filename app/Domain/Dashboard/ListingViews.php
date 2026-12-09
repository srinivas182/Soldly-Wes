<?php

namespace App\Domain\Dashboard;

use App\Domain\Listing\Models\Listing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Counts people viewing a listing's page: once per visitor per day, never bots or the owner. */
class ListingViews
{
    private const BOTS = '/bot|crawl|spider|slurp|facebookexternalhit|preview|monitor|curl|wget|python|headless|lighthouse/i';

    public function record(Request $request, Listing $listing): void
    {
        $agent = (string) $request->userAgent();
        if ($agent === '' || preg_match(self::BOTS, $agent) === 1 || $request->header('Purpose') === 'prefetch' || $request->header('X-Inertia-Partial-Data') !== null) {
            return;
        }
        $user = $request->user();
        if ($user !== null && ($listing->seller_id === $user->getKey() || ($listing->agency_id !== null && $user->agencies()->whereKey($listing->agency_id)->exists()))) {
            return;
        }
        $date = now('Australia/Sydney')->toDateString();
        $key = "viewed.{$listing->id}";
        if ($request->hasSession()) {
            if ($request->session()->get($key) === $date) {
                return;
            }
            $request->session()->put($key, $date);
        }
        DB::table('listing_views')->upsert([['listing_id' => $listing->id, 'date' => $date, 'views' => 1]], ['listing_id', 'date'], ['views' => DB::raw('listing_views.views + 1')]);
    }
}
