<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Listing\Import\ListingImport;
use App\Domain\Listing\Import\ListingImportItem;
use App\Domain\Listing\Import\ListingImports;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Switch to SoldSolo: upload a REAXML export (or give its address), check the dry run, match
 * agents, import as drafts, and undo within 7 days.
 */
class ListingImportController extends Controller
{
    public function __construct(private readonly ListingImports $imports, private readonly CurrentAgency $current) {}

    public function index(Request $request): Response
    {
        $agency = $this->current->get();
        abort_if($agency === null, 404);
        $imports = ListingImport::query()->where('agency_id', $agency->id)->latest('id')->limit(10)->get();
        $photos = ListingImportItem::query()->whereIn('listing_import_id', $imports->pluck('id'))
            ->selectRaw('listing_import_id, sum(photos_expected) as expected, sum(photos_done) as done, sum(photos_failed) as failed')
            ->groupBy('listing_import_id')->get()->keyBy('listing_import_id');
        $preview = $imports->firstWhere('status', 'preview');

        return Inertia::render('areas/agency/import', [
            'preview' => $preview === null ? null : ['id' => $preview->id, 'source' => $preview->source_name, ...$preview->preview],
            'team' => $agency->members()->wherePivot('status', 'active')->orderBy('name')->get(['users.id', 'users.name'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values(),
            'history' => $imports->where('status', '!=', 'preview')->map(fn (ListingImport $i) => [
                'id' => $i->id,
                'source' => $i->source_name,
                'status' => $i->status,
                'summary' => $i->summary,
                'photos' => ['expected' => (int) ($photos->get($i->id)->expected ?? 0), 'done' => (int) ($photos->get($i->id)->done ?? 0), 'failed' => (int) ($photos->get($i->id)->failed ?? 0)],
                'at' => $i->created_at->toIso8601String(),
                'can_undo' => $i->canUndo(),
                'undo_until' => $i->undo_until?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $agency = $this->current->get();
        abort_if($agency === null, 404);
        $data = $request->validate([
            'file' => ['nullable', 'required_without:url', 'file', 'max:20480'],
            'url' => ['nullable', 'required_without:file', 'string', 'max:500'],
            'with_history' => ['sometimes', 'boolean'],
        ]);
        $history = $request->boolean('with_history', true);
        // A new dry run replaces one that was never run.
        ListingImport::query()->where('agency_id', $agency->id)->where('status', 'preview')->delete();

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            abort_if(is_array($file) || $file === null, 422);
            $this->imports->preview($agency, (string) $file->get(), $file->getClientOriginalName(), $this->authUser($request), $history);
        } else {
            $url = (string) $data['url'];
            $this->imports->preview($agency, $this->imports->fetch($url), $url, $this->authUser($request), $history);
        }

        return back();
    }

    public function run(Request $request, int $import): RedirectResponse
    {
        $data = $request->validate(['agents' => ['array'], 'agents.*' => ['nullable', 'regex:/^(\d+|invite)$/']]);
        /** @var array<string, int|string|null> $agents */
        $agents = $data['agents'] ?? [];
        $problems = $this->imports->start($this->find($import), $agents, $this->authUser($request));
        $message = 'Importing now. Current listings arrive as drafts and sold ones as history; photos follow in the next few minutes.';

        return back()->with('status', $problems === [] ? $message : $message.' Not invited: '.implode('; ', $problems));
    }

    public function cancel(int $import): RedirectResponse
    {
        $model = $this->find($import);
        abort_unless($model->status === 'preview', 422);
        $model->delete();

        return back();
    }

    public function undo(Request $request, int $import): RedirectResponse
    {
        $count = $this->imports->undo($this->find($import), $this->authUser($request));

        return back()->with('status', "Import undone: {$count} draft listings removed or restored.");
    }

    private function find(int $id): ListingImport
    {
        $agency = $this->current->get();
        abort_if($agency === null, 404);

        return ListingImport::query()->where('agency_id', $agency->id)->findOrFail($id);
    }
}
