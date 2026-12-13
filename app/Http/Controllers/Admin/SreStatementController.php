<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Sre\Statements\SreStatement;
use App\Domain\Sre\Statements\SreStatements;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Finance: the monthly SRE statement and its reconciliation (Sprint 32.1). */
class SreStatementController extends Controller
{
    public function __construct(private readonly SreStatements $statements) {}

    public static function routes(): void
    {
        Route::middleware('platform:super_admin')->group(function (): void {
            Route::get('sre-statement', [self::class, 'show'])->name('sre-statement');
            Route::post('sre-statement/{period}/figures', [self::class, 'figures'])->name('sre-statement.figures');
            Route::post('sre-statement/{period}/fetch', [self::class, 'fetch'])->middleware('throttle:10,1')->name('sre-statement.fetch');
            Route::put('sre-statement/{period}/notes', [self::class, 'note'])->name('sre-statement.note');
            Route::post('sre-statement/{period}/close', [self::class, 'close'])->name('sre-statement.close');
            Route::get('sre-statement/{period}.{format}', [self::class, 'download'])->where('format', 'csv|pdf')->name('sre-statement.download');
        });
    }

    public function show(Request $request): Response
    {
        $period = (string) $request->query('period', now('Australia/Sydney')->subMonth()->format('Y-m'));
        abort_unless(SreStatements::valid($period), 404);
        $months = collect(range(0, 11))->map(fn (int $i) => now('Australia/Sydney')->startOfMonth()->subMonths($i)->format('Y-m'))->all();
        $closed = SreStatement::query()->where('status', 'closed')->pluck('period')->all();

        return Inertia::render('admin/sre-statement', [
            'statement' => $this->statements->view($period),
            'months' => array_map(fn (string $m) => ['period' => $m, 'closed' => in_array($m, $closed, true)], $months),
        ]);
    }

    public function figures(Request $request, string $period): RedirectResponse
    {
        $this->period($period);
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);
        $count = $this->statements->importCsv($period, (string) file_get_contents((string) $request->file('file')?->getRealPath()), $this->user($request));

        return back()->with('status', "{$count} lines from socialrealestate.ai loaded.");
    }

    public function fetch(Request $request, string $period): RedirectResponse
    {
        $this->period($period);
        $count = $this->statements->fetchFromSre($period, $this->user($request));

        return back()->with('status', "{$count} lines from socialrealestate.ai loaded.");
    }

    public function note(Request $request, string $period): RedirectResponse
    {
        $this->period($period);
        $data = $request->validate(['reference' => ['required', 'string', 'max:64'], 'note' => ['nullable', 'string', 'max:500']]);
        $this->statements->note($period, (string) $data['reference'], $data['note'] ?? null, $this->user($request));

        return back();
    }

    public function close(Request $request, string $period): RedirectResponse
    {
        $this->period($period);
        $this->statements->close($period, $this->user($request));

        return back()->with('status', 'Month closed and sent to socialrealestate.ai.');
    }

    public function download(string $period, string $format): HttpResponse
    {
        $this->period($period);

        return $format === 'pdf'
            ? response($this->statements->pdf($period), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"soldly-sre-statement-{$period}.pdf\""])
            : response($this->statements->csv($period), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"soldly-sre-statement-{$period}.csv\""]);
    }

    private function period(string $period): void
    {
        abort_unless(SreStatements::valid($period), 404);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
