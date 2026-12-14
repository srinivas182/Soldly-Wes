<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Agency\Move\AgencyMoves;
use App\Domain\Agency\Move\Import\ColumnMatcher;
use App\Domain\Agency\Move\Import\Fields;
use App\Domain\Agency\Move\Import\MoveImport;
use App\Domain\Agency\Move\Import\MoveImports;
use App\Domain\Agency\Move\Import\VendorGuides;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** "Bring your data": any system, any export, three screens, free (Sprint 34.2). */
class MoveImportController extends Controller
{
    public function __construct(private readonly MoveImports $imports, private readonly CurrentAgency $current) {}

    /** Inside the principal-and-admin group. */
    public static function routes(): void
    {
        Route::get('move/import', [self::class, 'show'])->name('move.import');
        Route::post('move/import', [self::class, 'upload'])->middleware('throttle:20,1')->name('move.import.upload');
        Route::put('move/import/{import}/files/{index}/columns', [self::class, 'columns'])->whereNumber(['import', 'index'])->name('move.import.columns');
        Route::post('move/import/{import}/files/{index}/confirm', [self::class, 'confirm'])->whereNumber(['import', 'index'])->name('move.import.confirm');
        Route::put('move/import/{import}/files/{index}/kind', [self::class, 'kind'])->whereNumber(['import', 'index'])->name('move.import.kind');
        Route::put('move/import/{import}/files/{index}/dates', [self::class, 'dates'])->whereNumber(['import', 'index'])->name('move.import.dates');
        Route::put('move/import/{import}/agents', [self::class, 'agent'])->whereNumber('import')->name('move.import.agent');
        Route::post('move/import/{import}/start', [self::class, 'start'])->whereNumber('import')->middleware('throttle:5,1')->name('move.import.start');
        Route::post('move/import/{import}/undo', [self::class, 'undo'])->whereNumber('import')->name('move.import.undo');
        Route::post('move/import/{import}/discard', [self::class, 'discard'])->whereNumber('import')->name('move.import.discard');
        Route::get('move/import/{import}/left-out.csv', [self::class, 'leftOut'])->whereNumber('import')->name('move.import.left-out');
    }

    public function show(Request $request): Response
    {
        $agency = $this->current->get();
        abort_if($agency === null, 404);
        $import = $this->imports->latest($agency);

        return Inertia::render('areas/agency/move-import', [
            'vendors' => collect(AgencyMoves::SOURCES)->map(fn (array $s, string $key) => ['key' => $key, 'label' => $s['label'], 'guide' => VendorGuides::for($key),
                'checked' => in_array($key, (array) config('imports.verified_vendors', []), true)])->values(),
            'request_email' => VendorGuides::requestEmail($agency->name),
            'import' => $import === null ? null : [
                'id' => $import->id,
                'vendor' => $import->vendor,
                'vendor_label' => AgencyMoves::SOURCES[$import->vendor]['label'] ?? $import->vendor,
                'files' => array_map(fn (array $f) => [
                    'name' => $f['name'], 'kind' => $f['kind'], 'format' => $f['format'], 'problem' => $f['problem'], 'rows' => $f['rows'],
                    'map' => $f['map'], 'status' => $f['status'] ?? [], 'reasons' => $f['reasons'] ?? [], 'columns' => $f['columns'] ?? [], 'date_order' => $f['date_order'] ?? 'none',
                    'choices' => in_array($f['kind'], Fields::KINDS, true) ? Fields::choices((string) $f['kind']) : [],
                ], $import->files),
                'preview' => $import->preview,
                'created_at' => $import->created_at->toIso8601String(),
                ...$this->imports->status($import),
            ],
            'team' => $agency->members()->wherePivot('status', 'active')->orderBy('users.name')->get(['users.id', 'users.name'])->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values(),
            'keep' => ColumnMatcher::KEEP,
            'from' => is_string($request->query('from')) && isset(AgencyMoves::SOURCES[$request->query('from')]) ? $request->query('from') : null, // from the sign-up step (Sprint 34.4)
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $agency = $this->current->get();
        abort_if($agency === null, 404);
        $data = $request->validate([
            'vendor' => ['required', Rule::in(array_keys(AgencyMoves::SOURCES))],
            'files' => ['required', 'array', 'min:1', 'max:20'],
            'files.*' => ['file', 'max:51200'],
        ]);
        $files = $request->file('files');
        $uploads = is_array($files) ? array_values($files) : [];
        $this->imports->preview($agency, (string) $data['vendor'], $uploads, $this->authUser($request));

        return to_route('agency.move.import');
    }

    public function columns(Request $request, int $import, int $index): RedirectResponse
    {
        $data = $request->validate(['map' => ['required', 'array'], 'map.*' => ['nullable', 'string', 'max:40']]);
        /** @var array<string, string|null> $map */
        $map = $data['map'];
        $this->imports->remap($this->find($import), $index, $map, $this->authUser($request));

        return back();
    }

    public function confirm(Request $request, int $import, int $index): RedirectResponse
    {
        $this->imports->confirm($this->find($import), $index, $this->authUser($request));

        return back();
    }

    public function kind(Request $request, int $import, int $index): RedirectResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in([...Fields::KINDS, 'skip'])]]);
        $this->imports->setKind($this->find($import), $index, $data['kind'], $this->authUser($request));

        return back();
    }

    public function dates(Request $request, int $import, int $index): RedirectResponse
    {
        $data = $request->validate(['order' => ['required', Rule::in(['dmy', 'mdy'])]]);
        $this->imports->setDateOrder($this->find($import), $index, $data['order'], $this->authUser($request));

        return back();
    }

    public function agent(Request $request, int $import): RedirectResponse
    {
        $data = $request->validate(['key' => ['required', 'string', 'max:200'], 'choice' => ['required', 'string', 'max:20']]);
        $this->imports->setAgent($this->find($import), $data['key'], $data['choice']);

        return back();
    }

    public function start(Request $request, int $import): RedirectResponse
    {
        $this->imports->start($this->find($import), $this->authUser($request));

        return back()->with('status', 'Bringing it all in. You can leave this page; we\'ll keep going.');
    }

    public function undo(Request $request, int $import): RedirectResponse
    {
        $this->imports->undo($this->find($import), $this->authUser($request));

        return back()->with('status', 'Undone. Everything this import brought in has been taken out again.');
    }

    public function discard(int $import): RedirectResponse
    {
        $this->imports->discard($this->find($import));

        return to_route('agency.move.import');
    }

    public function leftOut(int $import): StreamedResponse
    {
        $csv = $this->imports->leftOut($this->find($import));

        return response()->streamDownload(function () use ($csv): void {
            echo $csv;
        }, 'left-out.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function find(int $id): MoveImport
    {
        $agency = $this->current->get();
        abort_if($agency === null, 404);

        return MoveImport::query()->where('agency_id', $agency->id)->findOrFail($id);
    }
}
