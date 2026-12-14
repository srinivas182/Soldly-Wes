<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Billing\Partners\PartnerStatements;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** Admin → Partner statement: the monthly revenue split between the partners (Sprint 35.8). Super admins only. */
class PartnerStatementsController extends Controller
{
    public function __construct(private readonly PartnerStatements $statements) {}

    public static function routes(): void
    {
        Route::middleware('platform:super_admin')->group(function (): void {
            Route::get('partner-statements', [self::class, 'index'])->name('partner-statements.index');
            Route::post('partner-statements/settings', [self::class, 'settings'])->name('partner-statements.settings');
            Route::post('partner-statements/{period}', [self::class, 'generate'])->where('period', '\d{4}-\d{2}')->middleware('throttle:10,1')->name('partner-statements.generate');
            Route::post('partner-statements/{period}/send', [self::class, 'send'])->where('period', '\d{4}-\d{2}')->middleware('throttle:5,1')->name('partner-statements.send');
            Route::get('partner-statements/{period}.csv', [self::class, 'csv'])->where('period', '\d{4}-\d{2}')->name('partner-statements.csv');
        });
    }

    public function index(Request $request): Response
    {
        $period = is_string($request->query('period')) && preg_match('/^\d{4}-\d{2}$/', (string) $request->query('period')) === 1
            ? (string) $request->query('period') : now('Australia/Sydney')->subMonthNoOverflow()->format('Y-m');

        return Inertia::render('admin/partner-statements', [
            'period' => $period,
            'statement' => $this->statements->find($period),
            'periods' => DB::table('partner_statements')->orderByDesc('period')->limit(24)->get(['period', 'generated_at', 'sent_at']),
            'settings' => $this->statements->settings(),
        ]);
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'partner_a_name' => ['required', 'string', 'max:120'], 'partner_a_email' => ['nullable', 'email', 'max:190'],
            'partner_b_name' => ['required', 'string', 'max:120'], 'partner_b_email' => ['nullable', 'email', 'max:190'],
            'split_a_percent' => ['required', 'integer', 'min:0', 'max:100'],
        ]);
        $this->statements->saveSettings($data, $this->authUser($request));

        return back()->with('status', 'Partner details saved.');
    }

    public function generate(Request $request, string $period): RedirectResponse
    {
        $this->statements->generate($period, $this->authUser($request));

        return redirect('/admin/partner-statements?period='.$period)->with('status', 'Statement worked out.');
    }

    public function send(Request $request, string $period): RedirectResponse
    {
        $n = $this->statements->send($period, $this->authUser($request));

        return back()->with('status', "Statement emailed to {$n} ".($n === 1 ? 'partner' : 'partners').'.');
    }

    public function csv(string $period): \Illuminate\Http\Response
    {
        $this->statements->bounds($period);

        return response($this->statements->csv($period), 200, ['Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"soldsolo-partner-statement-{$period}.csv\""]);
    }
}
