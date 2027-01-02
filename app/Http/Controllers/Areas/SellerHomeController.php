<?php

namespace App\Http\Controllers\Areas;

use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Buyer\Invitations;
use App\Domain\Dashboard\ActionDashboard;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Leads\SellerAgent;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Live\LiveNotice;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingStatusChanges;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Listing\Review\ListingReview;
use App\Domain\Listing\Review\ReviewStatus;
use App\Domain\Listing\Score\ListingScore;
use App\Domain\Marketplace\Models\FullServiceMove;
use App\Domain\Marketplace\Models\SellerReport;
use App\Domain\Seller\Checkout\PackageChoices;
use App\Domain\Shared\Checklist\ChecklistRegistry;
use App\Domain\Sre\SreMemberships;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Syndication\PortalStatus;
use App\Domain\Voice\PrivateLines;
use App\Domain\Voice\VoiceAgent;
use App\Http\Controllers\Coach\CoachController;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Private seller back office home ("My sale", mockup 06): today's actions first, then the week,
 * the next inspection, buyer feedback and each listing with its portals.
 */
class SellerHomeController extends Controller
{
    /** The seller closed "Your listing is live" (Sprint 71.4). */
    public function liveSeen(Request $request, string $listing, LiveNotice $notice): RedirectResponse
    {
        $model = Listing::acrossAgencies()->where('public_id', $listing)->where('seller_id', $this->authUser($request)->id)->firstOrFail();
        $notice->seen($model);

        return back();
    }

    /** The seller agreed to the Privacy Notice; a live listing gets its private number straight away (Sprint 71.5). */
    public function privacyConsent(Request $request, string $listing, PrivateLines $lines): RedirectResponse
    {
        $request->validate(['agree' => ['accepted']], ['agree.accepted' => 'Tick the box to agree to the Privacy Notice.']);
        $user = $this->authUser($request);
        $model = Listing::acrossAgencies()->where('public_id', $listing)->where('seller_id', $user->id)->firstOrFail();
        $lines->consent($model, $user);
        try {
            $line = $lines->setUp($model->refresh(), $user);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('status', $line !== null ? 'Your private number is ready: '.$line->display().'.' : 'Thanks. Your private number is set up when your listing goes live.');
    }

    /** Sprint 73.2: the seller chooses whether buyer texts also go to their mobile (they are always in the inbox). */
    public function forwardTexts(Request $request, string $listing, PrivateLines $lines): RedirectResponse
    {
        $user = $this->authUser($request);
        $model = Listing::acrossAgencies()->where('public_id', $listing)->where('seller_id', $user->id)->firstOrFail();
        $on = $request->validate(['on' => ['required', 'boolean']])['on'];
        try {
            $lines->forwardTexts($model, (bool) $on, $user);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('status', $on ? 'Buyer texts now also come to your mobile.' : 'Buyer texts now come to your inbox only.');
    }

    /** Demo only: a made-up buyer texts the private number (Sprint 71.5). */
    public function tryPrivateText(Request $request, string $listing, PrivateLines $lines, VoiceAgent $agent): RedirectResponse
    {
        $model = Listing::acrossAgencies()->where('public_id', $listing)->where('seller_id', $this->authUser($request)->id)->firstOrFail();
        try {
            $lines->tryText($model, $agent);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('status', 'A test buyer texted your private number. See it in your inbox'.($lines->forwarding($model) ? ', and the text to your mobile in Messages sent.' : '.'));
    }

    public function __invoke(Request $request, PackageChoices $choices, ActionDashboard $dashboard, ChecklistRegistry $checklists, ListingScore $scores, PublicListings $public, ListingStatusChanges $statuses, PortalStatus $portals): Response
    {
        $user = $this->authUser($request);

        $models = Listing::acrossAgencies()
            ->with('package')
            ->where('seller_id', $user->id)
            ->latest('id')
            ->get();
        $enquiries = Enquiry::acrossAgencies()->whereIn('listing_id', $models->pluck('id'))->latest('received_at')->get()->groupBy('listing_id');
        $reviews = ListingReview::query()->whereIn('listing_id', $models->pluck('id'))->orderBy('id')->get()->keyBy('listing_id');
        $portalsDue = Order::query()->with('items')->where('kind', OrderKind::ExtraPortals)->where('status', OrderStatus::Pending)
            ->whereIn('listing_id', $models->pluck('id'))->latest('id')->get()->unique('listing_id')->keyBy('listing_id');

        $listings = $models
            ->map(fn (Listing $listing) => [
                'id' => $listing->public_id,
                'address' => $listing->displayAddress(),
                'status' => $listing->status->value,
                'statusLabel' => $listing->status->label(),
                'price' => $listing->price_display,
                'rental' => $listing->listing_type === ListingType::Rental, // a private landlord's rental (Sprint 17.3)
                'beds' => $listing->bedrooms,
                'baths' => $listing->bathrooms,
                'cars' => $listing->car_spaces,
                'package' => $listing->package?->name,
                'packages' => $choices->forListing($listing), // "Your package" with upgrades (Sprint 75.2)
                'review' => ($review = $reviews->get($listing->id)) === null ? null : [
                    'status' => $review->status->value,
                    'label' => $review->status->label(),
                    'reason' => $review->status === ReviewStatus::ChangesRequested ? $review->reason : null,
                    'due_at' => $review->due_at->toIso8601String(),
                ],
                'canSubmit' => $listing->seller_package_id !== null && $listing->status === ListingStatus::Draft,
                'score' => ($score = $scores->store($listing, $scores->for($listing)))['score'],
                'coach' => CoachController::forListing($listing), // Sprint 16.1
                // QA, 2 Jan 2027: extra portals HQ confirmed and waiting for payment, on My sale too (not only on the order page)
                'portals_due' => ($due = $portalsDue->get($listing->id)) === null ? null : [
                    'order' => $due->public_id, 'total_cents' => $due->total_cents,
                    'portals' => $due->items->map(fn ($i) => preg_match('/^Listing on (.+?) \(/', (string) $i->description, $m) === 1 ? $m[1] : (string) $i->description)->values(),
                ],
                'nextFix' => $listing->status === ListingStatus::Draft ? $score['next'] : null,
                // The full address on the site that shows it (Soldly Homes for private sellers): retest 30 Dec 2026, Sprint 70.10.
                'url' => in_array($listing->status, PublicListings::VISIBLE, true) ? $public->absoluteUrl($listing) : null,
                'statusOptions' => $statuses->options($listing),
                'live' => app(LiveNotice::class)->panel($listing, $reviews->get($listing->id)), // Sprint 71.4
                'private_number' => app(PrivateLines::class)->panel($listing), // Sprint 71.5
                'portals' => array_map(fn (array $p) => ['name' => $p['name'], 'status' => $p['status'], 'label' => $p['label'], 'ad_url' => $p['ad_url']], $portals->for($listing)),
                // Buyer demand and "send to matched buyers" (Sprint 9.3).
                'buyers' => $listing->listing_type === ListingType::Sale ? app(Invitations::class)->panel($listing) : null,
                // The weekly report (Sprint 10.5).
                'report' => SellerReport::query()->where('listing_id', $listing->id)->latest('week_starting')->first()?->toDisplay(),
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

        $ids = $models->pluck('id');

        return Inertia::render('areas/seller/home', [
            'actions' => $dashboard->actions($user, 'seller'),
            'week' => $models->isEmpty() ? null : $dashboard->week($ids),
            'nextInspection' => $dashboard->next($ids, 'seller'),
            'feedback' => $dashboard->feedback($ids),
            'listings' => $listings,
            'checklist' => $checklists->evaluate('seller_onboarding', $user),
            'sre' => app(SreMemberships::class)->panel(app(SreMemberships::class)->forUser($user->id)),
            'agent' => app(SellerAgent::class)->panel($user), // Sprint 70.2: "Your agent"
            'helpLinks' => [
                'appraisal' => rtrim((string) config('app.url'), '/').'/appraisal',
                'estimate' => ($house = Storefront::query()->where('is_house', true)->first()) !== null ? rtrim($house->url(), '/').'/estimate' : null,
            ],
            'moved' => FullServiceMove::query()->with(['agency', 'listing'])->where('seller_id', $user->id)->where('status', 'moved')->latest('id')->get()
                ->map(fn (FullServiceMove $m) => ['address' => $m->listing->displayAddress(), 'agency' => $m->agency->name, 'agent' => $m->agent?->name])->values(),
        ]);
    }
}
