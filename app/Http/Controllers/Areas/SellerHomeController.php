<?php

namespace App\Http\Controllers\Areas;

use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingStatusChanges;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Listing\Review\ListingReview;
use App\Domain\Listing\Review\ReviewStatus;
use App\Domain\Listing\Score\ListingScore;
use App\Domain\Shared\Checklist\ChecklistRegistry;
use App\Domain\Sre\SreMemberships;
use App\Domain\Syndication\PortalStatus;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Private seller back office home. The full "My sale" dashboard (mockup 06) comes in Sprint 1.
 */
class SellerHomeController extends Controller
{
    public function __invoke(Request $request, ChecklistRegistry $checklists, ListingScore $scores, PublicListings $public, ListingStatusChanges $statuses, PortalStatus $portals): Response
    {
        $user = $this->authUser($request);

        $models = Listing::acrossAgencies()
            ->with('package')
            ->where('seller_id', $user->id)
            ->latest('id')
            ->get();
        $enquiries = Enquiry::acrossAgencies()->whereIn('listing_id', $models->pluck('id'))->latest('received_at')->get()->groupBy('listing_id');
        $reviews = ListingReview::query()->whereIn('listing_id', $models->pluck('id'))->orderBy('id')->get()->keyBy('listing_id');

        $listings = $models
            ->map(fn (Listing $listing) => [
                'id' => $listing->public_id,
                'address' => $listing->displayAddress(),
                'status' => $listing->status->value,
                'statusLabel' => $listing->status->label(),
                'price' => $listing->price_display,
                'beds' => $listing->bedrooms,
                'baths' => $listing->bathrooms,
                'cars' => $listing->car_spaces,
                'package' => $listing->package?->name,
                'review' => ($review = $reviews->get($listing->id)) === null ? null : [
                    'status' => $review->status->value,
                    'label' => $review->status->label(),
                    'reason' => $review->status === ReviewStatus::ChangesRequested ? $review->reason : null,
                    'due_at' => $review->due_at->toIso8601String(),
                ],
                'canSubmit' => $listing->seller_package_id !== null && $listing->status === ListingStatus::Draft,
                'score' => ($score = $scores->store($listing, $scores->for($listing)))['score'],
                'nextFix' => $listing->status === ListingStatus::Draft ? $score['next'] : null,
                'url' => in_array($listing->status, PublicListings::VISIBLE, true) ? $public->path($listing) : null,
                'statusOptions' => $statuses->options($listing),
                'portals' => array_map(fn (array $p) => ['name' => $p['name'], 'status' => $p['status'], 'label' => $p['label'], 'ad_url' => $p['ad_url']], $portals->for($listing)),
                'enquiryCount' => ($forListing = $enquiries->get($listing->id, collect()))->count(),
                'enquiries' => array_values($forListing->take(5)->map(fn (Enquiry $e) => [
                    'id' => $e->id,
                    'name' => $e->name,
                    'email' => $e->email,
                    'phone' => $e->phone,
                    'message' => $e->message,
                    'documents' => (bool) ($e->meta['documents'] ?? false),
                    'received_at' => $e->received_at->toIso8601String(),
                ])->all()),
            ]);

        return Inertia::render('areas/seller/home', [
            'listings' => $listings,
            'checklist' => $checklists->evaluate('seller_onboarding', $user),
            'sre' => app(SreMemberships::class)->panel(app(SreMemberships::class)->forUser($user->id)),
        ]);
    }
}
