<?php

namespace App\Http\Controllers\Seller;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Score\ListingScore;
use App\Domain\Storefront\Models\Storefront;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Listing Studio" in the seller menu (Sprint 21.1). One listing being worked on opens it straight
 * away; several show a choice; none explains how to start (a free price estimate on their storefront).
 */
class StudioEntryController extends Controller
{
    private const WORKING = [ListingStatus::Draft, ListingStatus::PendingApproval, ListingStatus::Active, ListingStatus::UnderOffer];

    public function __invoke(Request $request, ListingScore $scores): RedirectResponse|Response
    {
        /** @var User $user */
        $user = $request->user();
        $listings = Listing::acrossAgencies()->where('seller_id', $user->id)->latest('id')->get();
        $working = $listings->filter(fn (Listing $l) => in_array($l->status, self::WORKING, true))->values();

        if ($working->count() === 1 && ! $request->boolean('all')) {
            return redirect()->route('seller.listings.edit', $working->first()?->public_id);
        }

        $storefront = $user->storefront_id !== null ? Storefront::query()->find($user->storefront_id) : Storefront::query()->where('is_house', true)->first();

        return Inertia::render('areas/seller/studio', [
            'listings' => $listings->map(fn (Listing $l) => [
                'id' => $l->public_id,
                'address' => $l->displayAddress(),
                'status' => $l->status->value,
                'statusLabel' => $l->status->label(),
                'score' => $scores->for($l)['score'],
                'editable' => in_array($l->status, self::WORKING, true),
                'updated_at' => $l->updated_at?->toIso8601String(),
            ])->values()->all(),
            'estimateUrl' => $storefront?->url('/estimate'),
        ]);
    }
}
