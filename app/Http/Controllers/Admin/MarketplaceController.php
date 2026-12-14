<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Marketplace\MarketplaceReports;
use App\Domain\Marketplace\Models\AgencyReview;
use App\Domain\Marketplace\Models\AgencyService;
use App\Domain\Marketplace\Models\HelpTask;
use App\Domain\Marketplace\Models\HelpTaskOffer;
use App\Domain\Marketplace\Models\MarketplaceStatement;
use App\Domain\Marketplace\Reviews;
use App\Domain\Shared\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Get Help marketplace for the SoldSolo team (Sprint 10.4): jobs by state, requests nobody
 * answered, disputes, the monthly statements SoldSolo pays, and reviews to moderate.
 */
class MarketplaceController extends Controller
{
    public function __construct(private readonly Reviews $reviews, private readonly MarketplaceReports $reports, private readonly AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $asked = $request->query('month');
        $month = is_string($asked) && preg_match('/^\d{4}-\d{2}$/', $asked) === 1 ? Carbon::parse($asked.'-01')->startOfMonth() : now()->subMonthNoOverflow()->startOfMonth();

        return Inertia::render('admin/marketplace', [
            'by_state' => HelpTask::query()->where('created_at', '>=', now()->subDays(90))->toBase()->selectRaw('state, status, count(*) as n')->groupBy('state', 'status')->get()
                ->groupBy('state')->map(fn ($rows, $state) => ['state' => $state, 'total' => (int) $rows->sum('n'), 'statuses' => $rows->mapWithKeys(fn ($r) => [Brand::text(HelpTask::STATUSES[$r->status] ?? $r->status) => (int) $r->n])])->values(),
            'unanswered' => [
                'waiting' => HelpTaskOffer::query()->where('response', 'waiting')->whereNotNull('offered_at')->count(),
                'missed' => HelpTaskOffer::query()->where('response', 'missed')->where('offered_at', '>=', now()->subDays(30))->count(),
                'unmatched' => HelpTask::query()->where('status', 'unmatched')->where('created_at', '>=', now()->subDays(30))->latest('id')->limit(20)->get()
                    ->map(fn (HelpTask $t) => ['id' => $t->id, 'label' => $t->label(), 'address' => $t->address, 'urgent' => $t->urgent, 'at' => $t->created_at?->format('j M')])->values(),
            ],
            'disputes' => HelpTask::query()->where('status', 'disputed')->count(),
            'month' => $month->format('Y-m'),
            'month_label' => $month->format('F Y'),
            'statements' => MarketplaceStatement::query()->with('agency')->where('month', $month->toDateString())->orderBy('agency_id')->get()->map(fn (MarketplaceStatement $s) => [
                'id' => $s->id, 'agency' => $s->agency->name, 'jobs' => $s->jobs, 'gross' => AgencyService::money($s->gross_cents), 'fee' => AgencyService::money($s->fee_cents),
                'payable' => AgencyService::money($s->payable_cents), 'paid' => $s->paid_at?->format('j M Y'),
            ])->values(),
            'reviews' => AgencyReview::query()->with(['seller', 'agency'])->where('status', 'reported')->oldest('reported_at')->get()
                ->map(fn (AgencyReview $r) => [...$r->toPublicArray(), 'agency' => $r->agency->name, 'report_reason' => $r->report_reason])->values(),
            'reasons' => Reviews::REMOVAL_REASONS,
        ]);
    }

    public function statements(Request $request): RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $n = $this->reports->statements(Carbon::parse((string) $data['month'].'-01')->startOfMonth());

        return back()->with('status', "{$n} statements built.");
    }

    public function paid(Request $request, MarketplaceStatement $statement): RedirectResponse
    {
        $statement->forceFill(['paid_at' => now(), 'paid_by' => $request->user()?->getAuthIdentifier()])->save();
        $this->audit->log('marketplace_statement.paid', $statement, [], ['payable' => $statement->payable_cents]);

        return back()->with('status', 'Marked paid.');
    }

    public function review(Request $request, AgencyReview $review): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:keep,remove'], 'reason' => ['required_if:action,remove', 'nullable', 'string']]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $this->reviews->moderate($review, $user, (string) $data['action'], $data['reason'] ?? null);

        return back()->with('status', $data['action'] === 'remove' ? 'Review removed. The reason is logged.' : 'Review kept.');
    }
}
