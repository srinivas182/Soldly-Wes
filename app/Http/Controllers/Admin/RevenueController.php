<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Analytics\RevenueReport;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** Admin → Revenue and growth (Sprint 15A.2). Super admins only. */
class RevenueController extends Controller
{
    public const TABLES = ['monthly', 'plans', 'packages', 'states'];

    public static function routes(): void
    {
        Route::middleware('platform:super_admin')->group(function (): void {
            Route::get('revenue', [self::class, 'index'])->name('revenue');
            Route::get('revenue.csv', [self::class, 'csv'])->middleware('throttle:20,1')->name('revenue.csv');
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
        ]);
    }

    public function csv(Request $request, RevenueReport $report): SymfonyResponse
    {
        $months = $this->months($request);
        $table = in_array($request->query('table'), self::TABLES, true) ? (string) $request->query('table') : 'monthly';
        $rows = match ($table) {
            'plans' => $report->byPlan($months),
            'packages' => $report->byPackage($months),
            'states' => $report->byState($months),
            default => $report->monthly($months),
        };

        return response(RevenueReport::csv($rows), 200, [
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
