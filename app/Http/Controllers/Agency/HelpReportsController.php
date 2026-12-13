<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Marketplace\MarketplaceReports;
use App\Domain\Marketplace\Models\AgencyReview;
use App\Domain\Marketplace\Models\AgencyService;
use App\Domain\Marketplace\Models\FullServiceMove;
use App\Domain\Marketplace\Models\MarketplaceStatement;
use App\Domain\Marketplace\Reviews;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Get Help reports for the agency (Sprint 10.4): jobs and earnings by task and agent, reviews with
 * the one reply, where it ranks suburb by suburb, SoldSolo's monthly statements, and sellers who
 * moved to full service.
 */
class HelpReportsController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly MarketplaceReports $reports, private readonly Reviews $reviews) {}

    public function show(): Response
    {
        $agencyId = (int) $this->current->id();
        $since = now()->subMonths(12);
        $agents = AgentProfile::acrossAgencies()->with('user')->where('agency_id', $agencyId)->where('marketplace', true)->get();
        $latest = DB::table('marketplace_rank_snapshots')->where('agency_id', $agencyId)->max('taken_on');

        return Inertia::render('areas/agency/help-reports', [
            'totals' => $this->reports->figures($agencyId, null, $since),
            'agents' => $agents->map(fn (AgentProfile $a) => ['name' => $a->user->name ?? 'Agent', ...$this->reports->figures($agencyId, [$a->id], $since)])->values(),
            'reviews' => AgencyReview::query()->with('seller')->where('agency_id', $agencyId)->where('status', '!=', 'removed')->latest('id')->limit(50)->get()
                ->map(fn (AgencyReview $r) => [...$r->toPublicArray(), 'status' => $r->status])->values(),
            'ranking' => $latest === null ? [] : DB::table('marketplace_rank_snapshots as r')->join('suburbs as s', 's.id', '=', 'r.suburb_id')
                ->where('r.agency_id', $agencyId)->where('r.taken_on', $latest)->orderBy('s.name')->orderBy('r.task_type')
                ->get(['s.name as suburb', 'r.task_type', 'r.position', 'r.score'])
                ->map(fn ($r) => ['suburb' => $r->suburb, 'task' => (string) config("marketplace.tasks.{$r->task_type}.label", $r->task_type), 'position' => (int) $r->position, 'score' => (float) $r->score])->values(),
            'ranking_date' => $latest,
            'statements' => MarketplaceStatement::query()->where('agency_id', $agencyId)->latest('month')->limit(12)->get()->map(fn (MarketplaceStatement $s) => [
                'month' => $s->month->format('F Y'), 'jobs' => $s->jobs, 'gross' => AgencyService::money($s->gross_cents), 'fee' => AgencyService::money($s->fee_cents),
                'payable' => AgencyService::money($s->payable_cents), 'paid' => $s->paid_at?->format('j M Y'),
            ])->values(),
            'full_service' => $this->fullService($agencyId),
            'fee_percent' => (int) config('marketplace.fee_bps') / 100,
        ]);
    }

    public function reply(Request $request, AgencyReview $review): RedirectResponse
    {
        abort_unless($review->agency_id === $this->current->id(), 404);
        $data = $request->validate(['reply' => ['required', 'string', 'max:600']]);
        $this->reviews->reply($review, $this->user($request), (string) $data['reply']);

        return back()->with('status', 'Reply posted.');
    }

    public function report(Request $request, AgencyReview $review): RedirectResponse
    {
        abort_unless($review->agency_id === $this->current->id(), 404);
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        $this->reviews->report($review, $this->user($request), (string) $data['reason']);

        return back()->with('status', 'Sent to '.Brand::name().'. The review stays up while we look.');
    }

    /** Sellers who moved from a Get Help job to full service with the agency (Sprint 10.5). */
    protected function fullService(int $agencyId): int
    {
        return FullServiceMove::query()->where('agency_id', $agencyId)->where('status', 'moved')->count();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
