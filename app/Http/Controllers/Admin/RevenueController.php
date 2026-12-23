<?php

namespace App\Http\Controllers\Admin;

use App\Console\Commands\MetricsMonthlySummary;
use App\Domain\Analytics\RevenueReport;
use App\Domain\Hq\WorkQueue;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Settings\Settings;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** Admin → Revenue and growth (Sprint 15A.2). Super admins only. */
class RevenueController extends Controller
{
    public const TABLES = ['monthly', 'plans', 'packages', 'states', 'agencies'];

    public function __construct(private readonly Settings $settings, private readonly AuditLogger $audit) {}

    public static function routes(): void
    {
        Route::middleware('platform:super_admin')->group(function (): void {
            Route::get('revenue', [self::class, 'index'])->name('revenue');
            Route::get('revenue.csv', [self::class, 'csv'])->middleware('throttle:20,1')->name('revenue.csv');
            Route::put('revenue/summary', [self::class, 'summary'])->name('revenue.summary'); // Sprint 15A.3
        });
    }

    public function index(Request $request, RevenueReport $report): Response
    {
        $months = $this->months($request);

        return Inertia::render('admin/revenue', [
            'months' => $months,
            'choices' => RevenueReport::MONTHS,
            'monthly' => $report->monthly($months),
            'plans' => $report->byPlan($months),
            'packages' => $report->byPackage($months),
            'states' => $report->byState($months),
            'now_since' => $report->nowFiguresSince(),
            'marketplace' => $report->marketplace($months),
            'top_agencies' => $report->topAgencies($months),
            'monthly_summary' => (bool) $this->settings->get(MetricsMonthlySummary::SETTING, true),
            'payment_problems' => app(WorkQueue::class)->counts()['payments'], // Sprint 59.5
        ]);
    }

    /** The monthly summary email on or off (Sprint 15A.3). */
    public function summary(Request $request): RedirectResponse
    {
        $on = $request->validate(['on' => ['required', 'boolean']])['on'];
        $this->settings->set(MetricsMonthlySummary::SETTING, (bool) $on);
        $this->audit->log('analytics.monthly_summary', null, [], ['on' => (bool) $on]);

        return back()->with('status', $on ? 'The monthly summary email is on.' : 'The monthly summary email is off.');
    }

    public function csv(Request $request, RevenueReport $report): SymfonyResponse
    {
        $months = $this->months($request);
        $table = in_array($request->query('table'), self::TABLES, true) ? (string) $request->query('table') : 'monthly';
        $rows = match ($table) {
            'plans' => $report->byPlan($months),
            'packages' => $report->byPackage($months),
            'states' => $report->byState($months),
            'agencies' => $report->topAgencies($months),
            default => $report->monthly($months),
        };

        $headings = $table === 'agencies' ? ['agency', 'listed', 'sold', 'paid_cents'] : ['name', 'cents'];

        return response(RevenueReport::csv($rows, $headings), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"revenue-{$table}-{$months}-months.csv\"",
        ]);
    }

    private function months(Request $request): int
    {
        $months = (int) $request->query('months', '12');

        return in_array($months, RevenueReport::MONTHS, true) ? $months : 12;
    }
}
