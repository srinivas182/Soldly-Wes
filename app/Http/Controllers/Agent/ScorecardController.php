<?php

namespace App\Http\Controllers\Agent;

use App\Domain\Agency\Models\AgentProfile;
use App\Domain\AgentTools\AgentTools;
use App\Domain\Marketplace\MarketplaceReports;
use App\Domain\Marketplace\Models\AgencyReview;
use App\Domain\Marketplace\Models\AgencyService;
use App\Domain\Marketplace\Models\HelpTaskOffer;
use App\Domain\Performance\Kpis;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * An agent's Get Help scorecard (Sprint 10.4): jobs, how often and how fast the agency answers,
 * their rating, what they earned the agency, and plain advice on what to improve.
 */
class ScorecardController extends Controller
{
    public function __invoke(Request $request, CurrentAgency $current, MarketplaceReports $reports): Response
    {
        $agencyId = (int) $current->id();
        $profile = AgentProfile::acrossAgencies()->where('agency_id', $agencyId)->where('user_id', $request->user()?->getAuthIdentifier())->first();
        $figures = $reports->figures($agencyId, $profile !== null ? [$profile->id] : [0], now()->subMonths(12));
        $reviews = AgencyReview::query()->where('agent_profile_id', $profile->id ?? 0)->whereIn('status', ['live', 'reported']);
        $count = (clone $reviews)->count();
        $rating = $count === 0 ? null : round((float) (clone $reviews)->avg('stars'), 1);
        $missed = HelpTaskOffer::query()->where('agency_id', $agencyId)->where('response', 'missed')->where('offered_at', '>=', now()->subDays(90))->count();

        $tips = [];
        if ($profile === null || ! $profile->marketplace) {
            $tips[] = 'You are not taking Get Help jobs yet. Ask your principal to turn them on for you.';
        }
        if ($missed > 0) {
            $tips[] = "Your agency missed {$missed} job ".($missed === 1 ? 'request' : 'requests').' in the last 90 days. Answering every request, even with a no, keeps you higher in the list.';
        }
        if ($figures['cancelled'] > 0) {
            $tips[] = 'Cancelled jobs count against your ranking. Only accept jobs you can do.';
        }
        if ($rating !== null && $rating < 4.5) {
            $tips[] = 'Your rating is below 4.5. Send feedback the same day and keep the seller posted in the job\'s messages.';
        }
        if ($count < 5 && $figures['jobs'] > 0) {
            $tips[] = 'Ask sellers to leave a review when they confirm the job: with fewer than five reviews your rating counts as close to average.';
        }

        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $period = is_string($request->query('month')) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $request->query('month')) === 1 ? $request->query('month') : null;

        return Inertia::render('areas/agent/scorecard', [
            'kpis' => app(AgentTools::class)->enabled($agencyId, $user->id, 'goals') ? app(Kpis::class)->scorecard($agencyId, $user, $period) : null, // Sprint 33.7: goals, conversion, speed, sources
            'figures' => [...$figures, 'earned' => AgencyService::money($figures['earned_cents'])],
            'rating' => $rating,
            'reviews' => $count,
            'tips' => $tips === [] ? ['Keep it up: answer fast, finish what you accept, and keep sellers posted.'] : $tips,
        ]);
    }
}
