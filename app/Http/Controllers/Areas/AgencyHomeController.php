<?php

namespace App\Http\Controllers\Areas;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Dashboard\ActionDashboard;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Checklist\ChecklistRegistry;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Agency back office home (mockup 03): today's actions first (buyers waiting longest, today's
 * inspections by agent, follow-ups, fixes and approvals), then the week's numbers.
 */
class AgencyHomeController extends Controller
{
    public function __invoke(Request $request, CurrentAgency $currentAgency, ChecklistRegistry $checklists, ActionDashboard $dashboard): Response
    {
        $agency = $currentAgency->get();
        abort_if($agency === null, 403);

        $listings = Listing::query()->with(['portalStates.portal'])->latest('updated_at')->get();

        $portalRows = $listings->take(6)->map(fn (Listing $listing) => [
            'id' => $listing->public_id,
            'address' => $listing->displayAddress(),
            'status' => $listing->status->value,
            'statusLabel' => $listing->status->label(),
            'portals' => $listing->portalStates->map(fn (ListingPortalState $state) => [
                'portal' => $state->portal?->name,
                'status' => $state->status->value,
                'label' => $state->status->label(),
                'error' => $state->last_error,
            ])->values(),
        ])->values();

        $user = $this->authUser($request);

        return Inertia::render('areas/agency/home', [
            'agencyName' => $agency->name,
            // Sprint 58.3 (owner, 23 Dec 2026): the agency's public website, one tap from the dashboard.
            'website' => ($sf = $agency->storefront) !== null ? ['url' => $sf->url(), 'live' => $sf->isActive()] : null,
            'actions' => $dashboard->actions($user, 'agency'),
            'waiting' => $dashboard->waiting($user, 'agency'),
            'today' => $dashboard->today($user, 'agency'),
            'week' => $dashboard->week($dashboard->listingIds($user, 'agency')),
            'stats' => [
                'activeListings' => $listings->filter(fn (Listing $l) => $l->status->isPublic())->count(),
                'drafts' => $listings->where('status', ListingStatus::Draft)->count(),
                'newEnquiries' => $dashboard->needsReply($user, 'agency'), // the Inbox's "Needs a reply" (Sprint 23.1, AO-02)
                'team' => $agency->members()->count(),
            ],
            'portalRows' => $portalRows,
            'checklist' => $checklists->evaluate('agency_onboarding', $agency),
            'notice' => $this->notice($agency->loadMissing('subscription')),
            'sreOffer' => $this->sreOffer($agency, $user),
        ]);
    }

    /**
     * Auto-publish to socialrealestate.ai (Sprint 38.1): offered to a principal whose feed is off,
     * while it is free on their plan. One click switches it on; nothing happens without it.
     *
     * @return array{plan: string}|null
     */
    private function sreOffer(Agency $agency, User $user): ?array
    {
        if ($agency->sre_feed || $agency->members()->where('users.id', $user->id)->wherePivot('role', AgencyRole::Principal->value)->doesntExist()) {
            return null;
        }
        $plan = $agency->subscription?->plan;
        if ($plan !== null && ($plan->sre_feed_monthly_cents > 0 || $plan->sre_feed_yearly_cents > 0)) {
            return null;
        }

        return ['plan' => $plan->name ?? ''];
    }

    /**
     * The one banner that matters most right now: paused, overdue, trial ending, or licence check.
     *
     * @return array{tone: string, text: string, action: string|null, href: string|null}|null
     */
    private function notice(Agency $agency): ?array
    {
        $subscription = $agency->subscription;
        if ($subscription !== null) {
            if ($subscription->status === SubscriptionStatus::Paused) {
                return ['tone' => 'red', 'text' => 'Your storefront is paused. Live listings stay live; new listings wait until you subscribe.', 'action' => 'Restart subscription', 'href' => '/agency/billing'];
            }
            if ($subscription->status === SubscriptionStatus::PastDue) {
                $by = $subscription->grace_ends_at !== null ? ' by '.$subscription->grace_ends_at->timezone('Australia/Sydney')->format('j M') : '';

                return ['tone' => 'orange', 'text' => "Your last payment did not go through. Please update your card{$by}.", 'action' => 'Update card', 'href' => '/agency/billing'];
            }
            if ($subscription->status === SubscriptionStatus::Trialing && ! $subscription->hasCard()) {
                return ['tone' => 'blue', 'text' => 'Free trial: '.$subscription->trialDaysLeft().' days left. Add a card to keep going after your trial; no charge until it ends.', 'action' => 'Add a card', 'href' => '/agency/billing'];
            }
        }

        if (! $agency->isLicenceVerified()) {
            return ['tone' => 'gray', 'text' => 'We are checking your licence. Listings go to the portals once it is verified, usually within one business day.', 'action' => null, 'href' => null];
        }

        return null;
    }
}
