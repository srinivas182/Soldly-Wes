<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Analytics\RevenueReport;
use App\Domain\Billing\PaymentsReport;
use App\Domain\Sre\SreBilling;
use App\Domain\Sre\SrePayment;
use App\Domain\Sre\SreStripe;
use App\Http\Controllers\Controller;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** socialrealestate.ai's Stripe account and every payment to SRE (Sprint 48.1–48.2). Super admins only. */
class SrePaymentsController extends Controller
{
    public function __construct(private readonly SreStripe $sre) {}

    public static function routes(): void
    {
        Route::middleware('platform:super_admin')->group(function (): void {
            Route::get('sre-payments', [self::class, 'index'])->name('sre-payments');
            Route::post('sre-payments/onboarding', [self::class, 'onboarding'])->middleware('throttle:10,1')->name('sre-payments.onboarding');
            Route::get('sre-payments/return', [self::class, 'returned'])->name('sre-payments.return');
            Route::put('sre-payments/switch', [self::class, 'switch'])->name('sre-payments.switch');
            Route::get('payments-report', [self::class, 'report'])->name('payments-report'); // Sprint 48.4
            Route::get('payments-report.csv', [self::class, 'reportCsv'])->middleware('throttle:20,1')->name('payments-report.csv'); // PAYM-01, QA round 2
            Route::post('sre-payments/{payment}/refund', [self::class, 'refund'])->whereNumber('payment')->middleware('throttle:10,1')->name('sre-payments.refund'); // Sprint 48.2
        });
    }

    public function index(): Response
    {
        return Inertia::render('admin/sre-payments', [
            'stripe' => $this->sre->status(),
            'payments' => SrePayment::query()->with(['listing', 'sreOrder'])->latest('id')->limit(200)->get()->map(fn (SrePayment $p) => [
                'id' => $p->id, 'kind' => $p->kind, 'status' => $p->status, 'amount_cents' => $p->amount_cents, 'payer' => $p->payer,
                'listing' => $p->listing?->displayAddress(), 'package' => $p->sreOrder?->name, 'error' => $p->last_error,
                'date' => ($p->paid_at ?? $p->created_at)?->setTimezone('Australia/Sydney')->format('j M Y, g:ia'),
            ])->values(),
        ]);
    }

    /** HQ's payments report for a month (Sprint 48.4). */
    public function report(Request $request, PaymentsReport $report): Response
    {
        $period = $this->period($request);

        return Inertia::render('admin/payments-report', [
            'report' => $report->for($period),
            'months' => collect(range(0, 11))->map(fn (int $i) => now('Australia/Sydney')->startOfMonth()->subMonths($i)->format('Y-m'))->all(),
        ]);
    }

    /** Every payment in the month as a CSV, GST in its own column (PAYM-01, QA round 2). */
    public function reportCsv(Request $request, PaymentsReport $report): SymfonyResponse
    {
        $period = $this->period($request);

        return response(RevenueReport::csv($report->rows($period), PaymentsReport::CSV_HEADINGS), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"payments-{$period}.csv\"",
        ]);
    }

    private function period(Request $request): string
    {
        $period = (string) $request->query('period', now('Australia/Sydney')->format('Y-m'));
        abort_unless(preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $period) === 1, 404);

        return $period;
    }

    public function onboarding(Request $request): SymfonyResponse
    {
        return Inertia::location($this->sre->onboardingUrl($this->authUser($request), route('admin.sre-payments.return'), route('admin.sre-payments')));
    }

    /** Back from Stripe's onboarding: check how the account stands. */
    public function returned(): RedirectResponse
    {
        $this->sre->sync();

        return redirect()->route('admin.sre-payments')->with('status', $this->sre->ready() ? 'SRE\'s Stripe account is ready.' : 'Stripe still needs a few details from SRE.');
    }

    /** A full refund of an SRE package, taken back from SRE's account (Sprint 48.2). */
    public function refund(Request $request, int $payment, SreBilling $billing): RedirectResponse
    {
        $model = SrePayment::query()->where('kind', 'package')->findOrFail($payment);
        $request->validate(['confirm' => ['required', 'in:REFUND']], ['confirm.in' => 'Type REFUND to confirm.']);
        $billing->refund($model, $this->authUser($request));

        return back()->with('status', 'Refunded. The money came back from SRE\'s account and the order is cancelled.');
    }

    public function switch(Request $request): RedirectResponse
    {
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        if ($on && ! $this->sre->ready()) {
            return back()->withErrors(['on' => 'SRE\'s Stripe account isn\'t ready to take payments yet.']);
        }
        $this->sre->turn($on, $this->authUser($request));

        return back()->with('status', $on ? 'SRE is now paid through Stripe.' : 'SRE payments through Stripe are off. '.Brand::name().' pays SRE from the monthly statement.');
    }
}
