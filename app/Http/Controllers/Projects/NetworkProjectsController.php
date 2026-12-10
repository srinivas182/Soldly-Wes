<?php

namespace App\Http\Controllers\Projects;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Network\Models\Network;
use App\Domain\Network\Projects\Models\DeveloperAccess;
use App\Domain\Network\Projects\Models\Lot;
use App\Domain\Network\Projects\Models\Project;
use App\Domain\Network\Projects\Models\ProjectDocument;
use App\Domain\Network\Projects\Models\Reservation;
use App\Domain\Network\Projects\ProjectStock;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The network loads and runs its shared project stock (Sprint 18.4). */
class NetworkProjectsController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly ProjectStock $stock) {}

    public static function routes(): void
    {
        Route::get('projects', [self::class, 'index'])->name('projects.index');
        Route::post('projects', [self::class, 'store'])->name('projects.store');
        Route::get('projects/{project}', [self::class, 'show'])->whereNumber('project')->name('projects.show');
        Route::put('projects/{project}', [self::class, 'update'])->whereNumber('project')->name('projects.update');
        Route::post('projects/{project}/lots', [self::class, 'import'])->whereNumber('project')->middleware('throttle:20,1')->name('projects.lots.import');
        Route::put('projects/{project}/lots/{lot}', [self::class, 'lot'])->whereNumber(['project', 'lot'])->name('projects.lots.update');
        Route::put('projects/{project}/agents', [self::class, 'agents'])->whereNumber('project')->name('projects.agents');
        Route::post('projects/{project}/documents', [self::class, 'document'])->whereNumber('project')->middleware('throttle:20,1')->name('projects.documents.store');
        Route::delete('projects/{project}/documents/{document}', [self::class, 'deleteDocument'])->whereNumber(['project', 'document'])->name('projects.documents.destroy');
        Route::post('projects/{project}/developer', [self::class, 'developer'])->whereNumber('project')->middleware('throttle:10,1')->name('projects.developer');
        Route::post('projects/{project}/reservations/{reservation}/{action}', [self::class, 'reservation'])->whereNumber(['project', 'reservation'])
            ->whereIn('action', ['accept', 'decline', 'exchange', 'settle', 'cancel'])->name('projects.reservations.action');
    }

    public function index(): Response
    {
        $agency = $this->agency();

        return Inertia::render('areas/agency/projects', [
            'projects' => Project::query()->where('agency_id', $agency->id)->latest('id')->get()->map(fn (Project $p) => [
                'id' => $p->id, 'name' => $p->name, 'suburb' => $p->suburb_name, 'state' => $p->state, 'kind' => Project::KINDS[$p->kind] ?? $p->kind, 'status' => $p->status,
                'progress' => $this->stock->progress($p),
            ])->values(),
            'kinds' => Project::KINDS,
            'countries' => $this->countries(),
        ]);
    }

    /** @return array<string, array{name: string, states: array<string, string>}> the countries this network works in (Sprint 18.5) */
    private function countries(): array
    {
        $network = Network::query()->where('agency_id', $this->agency()->id)->first();
        $out = [];
        foreach ($network->countries ?? ['AU'] as $code) {
            $out[$code] = ['name' => (string) config("countries.{$code}.name"), 'states' => (array) config("countries.{$code}.states")];
        }

        return $out;
    }

    public function store(Request $request): RedirectResponse
    {
        $project = $this->stock->create($this->agency(), $this->data($request), $this->user($request));

        return redirect('/agency/projects/'.$project->id)->with('status', 'Project added. Now load its lots.');
    }

    public function show(int $project): Response
    {
        $model = $this->find($project);
        $agency = $this->agency();

        return Inertia::render('areas/agency/project', [
            'project' => [...$model->only(['id', 'name', 'developer_name', 'kind', 'address', 'suburb_name', 'state', 'postcode', 'description', 'status', 'hold_hours',
                'max_holds_per_agent', 'sell_scope', 'commission_type', 'paid_on_exchange_percent', 'country', 'currency']), 'commission_value' => (float) $model->commission_value,
                'completion_date' => $model->completion_date?->toDateString(), 'public_url' => $agency->storefront?->url($model->path())],
            'progress' => $this->stock->progress($model),
            'lots' => $model->lots()->with(['stage', 'holder', 'project'])->get()->map(fn (Lot $l) => $l->toRow(null, true))->values(),
            'reservations' => $model->reservations()->with(['lot', 'agent'])->latest('id')->get()->map(fn (Reservation $r) => $r->toRow())->values(),
            'documents' => $model->documents()->get()->map(fn (ProjectDocument $d) => ['id' => $d->id, 'title' => $d->title, 'size' => $d->size, 'url' => "/project-documents/{$d->id}"])->values(),
            'agents' => AgencyMembership::query()->where('agency_id', $agency->id)->where('status', 'active')->with('user')->get()
                ->map(fn (AgencyMembership $m) => ['id' => $m->user_id, 'name' => (string) $m->user?->name])->sortBy('name')->values(),
            'selected' => DB::table('project_agents')->where('project_id', $model->id)->pluck('user_id'),
            'developers' => DeveloperAccess::query()->where('project_id', $model->id)->get()->map(fn (DeveloperAccess $d) => ['email' => $d->email, 'accepted' => $d->accepted_at !== null])->values(),
            'kinds' => Project::KINDS,
            'countries' => $this->countries(),
            'csv_columns' => ProjectStock::CSV_COLUMNS,
        ]);
    }

    public function update(Request $request, int $project): RedirectResponse
    {
        $this->find($project)->update($this->data($request));

        return back()->with('status', 'Project saved.');
    }

    public function import(Request $request, int $project): RedirectResponse
    {
        $model = $this->find($project);
        $data = $request->validate(['file' => ['nullable', 'file', 'mimes:csv,txt', 'max:2048', 'required_without:csv'], 'csv' => ['nullable', 'string', 'max:200000']]);
        $csv = $request->file('file')?->get() ?? (string) ($data['csv'] ?? '');
        $result = $this->stock->import($model, (string) $csv, $this->user($request));

        return back()->with('status', "Lots added: {$result['added']}. Updated: {$result['updated']}.".($result['skipped'] !== [] ? ' Not changed: '.implode(' ', array_slice($result['skipped'], 0, 5)) : ''));
    }

    public function lot(Request $request, int $project, int $lot): RedirectResponse
    {
        $model = Lot::query()->with('project.agency')->where('project_id', $this->find($project)->id)->findOrFail($lot);
        $data = $request->validate(['price' => ['nullable', 'numeric', 'min:10000'], 'action' => ['nullable', Rule::in(['withdraw', 'restore', 'release'])]]);
        if (($data['action'] ?? null) === 'release') {
            $this->stock->release($model, $this->user($request), asNetwork: true);
        } elseif (($data['action'] ?? null) === 'withdraw') {
            abort_unless(in_array($model->status, ['available', 'held'], true), 422);
            $model->forceFill(['status' => 'withdrawn', 'held_by' => null, 'held_until' => null])->save();
        } elseif (($data['action'] ?? null) === 'restore') {
            abort_unless($model->status === 'withdrawn', 422);
            $model->forceFill(['status' => 'available'])->save();
        }
        if (isset($data['price'])) {
            abort_unless(in_array($model->status, ['available', 'held', 'withdrawn'], true), 422);
            $model->forceFill(['price_cents' => (int) round((float) $data['price'] * 100)])->save();
        }

        return back()->with('status', "Lot {$model->lot_number} saved.");
    }

    public function agents(Request $request, int $project): RedirectResponse
    {
        $model = $this->find($project);
        $ids = array_map('intval', $request->validate(['agents' => ['array'], 'agents.*' => ['integer']])['agents'] ?? []);
        $team = AgencyMembership::query()->where('agency_id', $model->agency_id)->where('status', 'active')->whereIn('user_id', $ids)->pluck('user_id')->all();
        DB::transaction(function () use ($model, $team): void {
            DB::table('project_agents')->where('project_id', $model->id)->delete();
            DB::table('project_agents')->insert(array_map(fn ($id) => ['project_id' => $model->id, 'user_id' => $id], $team));
        });

        return back()->with('status', 'Agents saved.');
    }

    public function document(Request $request, int $project): RedirectResponse
    {
        $model = $this->find($project);
        $data = $request->validate(['title' => ['required', 'string', 'max:120'], 'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:20480']]);
        $file = $request->file('file');
        abort_if($file === null, 422);
        $path = $file->store('projects/'.$model->id, 'local');
        ProjectDocument::query()->create(['project_id' => $model->id, 'title' => $data['title'], 'path' => (string) $path, 'size' => (int) $file->getSize(), 'uploaded_by' => $this->user($request)->id]);

        return back()->with('status', 'Document added.');
    }

    public function deleteDocument(int $project, int $document): RedirectResponse
    {
        $doc = ProjectDocument::query()->where('project_id', $this->find($project)->id)->findOrFail($document);
        Storage::disk('local')->delete($doc->path);
        $doc->delete();

        return back()->with('status', 'Document removed.');
    }

    public function developer(Request $request, int $project): RedirectResponse
    {
        $model = $this->find($project);
        $this->stock->inviteDeveloper($model, (string) $request->validate(['email' => ['required', 'email', 'max:190']])['email'], $this->user($request));

        return back()->with('status', 'Invitation sent to the developer.');
    }

    public function reservation(Request $request, int $project, int $reservation, string $action): RedirectResponse
    {
        $model = Reservation::query()->with(['lot', 'agent', 'project.agency'])->where('project_id', $this->find($project)->id)->findOrFail($reservation);
        $this->act($this->stock, $model, $action, $request, $this->user($request));

        return back()->with('status', 'Reservation updated.');
    }

    /** Shared with the developer's login. */
    public static function act(ProjectStock $stock, Reservation $model, string $action, Request $request, User $user): void
    {
        match ($action) {
            'accept' => $stock->decide($model, true, null, $user),
            'decline' => $stock->decide($model, false, $request->validate(['reason' => ['nullable', 'string', 'max:300']])['reason'] ?? null, $user),
            'exchange' => $stock->exchange($model, $user),
            'settle' => $stock->settle($model, $user),
            default => $stock->cancel($model, $user),
        };
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        $network = Network::query()->where('agency_id', $this->agency()->id)->first();
        $countries = $network->countries ?? ['AU'];
        $country = in_array($request->input('country'), $countries, true) ? (string) $request->input('country') : 'AU';
        $data = $request->validate([
            'country' => ['sometimes', Rule::in($countries)],
            'name' => ['required', 'string', 'max:120'], 'developer_name' => ['nullable', 'string', 'max:120'], 'kind' => ['required', Rule::in(array_keys(Project::KINDS))],
            'address' => ['nullable', 'string', 'max:200'], 'suburb_name' => ['required', 'string', 'max:80'], 'state' => ['required', Rule::in(array_keys((array) config('countries.'.$country.'.states')))],
            'postcode' => ['nullable', 'regex:'.config('countries.'.$country.'.postcode')], 'description' => ['nullable', 'string', 'max:5000'], 'status' => ['sometimes', Rule::in(['draft', 'selling', 'closed'])],
            'hold_hours' => ['sometimes', 'integer', 'min:1', 'max:168'], 'max_holds_per_agent' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'sell_scope' => ['sometimes', Rule::in(['network', 'selected'])], 'commission_type' => ['sometimes', Rule::in(['percent', 'flat'])],
            'commission_value' => ['sometimes', 'numeric', 'min:0', 'max:1000000'], 'paid_on_exchange_percent' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'completion_date' => ['nullable', 'date'],
        ], ['postcode.regex' => 'Enter a '.strtolower((string) config('countries.'.$country.'.postcode_label')).'.']);

        return [...$data, 'country' => $country, 'currency' => (string) config('countries.'.$country.'.currency')]; // Sprint 18.5
    }

    private function find(int $id): Project
    {
        return Project::query()->with('agency')->where('agency_id', $this->agency()->id)->findOrFail($id);
    }

    private function agency(): Agency
    {
        $agency = $this->current->get();
        abort_if($agency === null, 403);

        return $agency;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
