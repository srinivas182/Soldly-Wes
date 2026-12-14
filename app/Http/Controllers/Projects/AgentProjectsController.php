<?php

namespace App\Http\Controllers\Projects;

use App\Domain\Network\Projects\Models\Lot;
use App\Domain\Network\Projects\Models\Project;
use App\Domain\Network\Projects\Models\ProjectDocument;
use App\Domain\Network\Projects\Models\Reservation;
use App\Domain\Network\Projects\ProjectStock;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** Network agents sell shared project stock (Sprint 18.4): live availability, holds and reservations. */
class AgentProjectsController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly ProjectStock $stock) {}

    public static function routes(): void
    {
        Route::middleware('plan.feature:projects')->group(function (): void { // Sprint 38.2
            Route::get('projects', [self::class, 'index'])->name('projects.index');
            Route::get('projects/{project}', [self::class, 'show'])->whereNumber('project')->name('projects.show');
            Route::post('projects/{project}/lots/{lot}/hold', [self::class, 'hold'])->whereNumber(['project', 'lot'])->middleware('throttle:30,1')->name('projects.hold');
            Route::post('projects/{project}/lots/{lot}/release', [self::class, 'release'])->whereNumber(['project', 'lot'])->name('projects.release');
            Route::post('projects/{project}/lots/{lot}/reserve', [self::class, 'reserve'])->whereNumber(['project', 'lot'])->middleware('throttle:20,1')->name('projects.reserve');
        });
    }

    public function index(Request $request): Response
    {
        $user = $this->user($request);

        return Inertia::render('areas/agent/projects', [
            'projects' => $this->stock->sellable($user, $this->agencyId())->map(fn (Project $p) => [
                'id' => $p->id, 'name' => $p->name, 'suburb' => $p->suburb_name, 'state' => $p->state, 'kind' => Project::KINDS[$p->kind] ?? $p->kind,
                'available' => $this->stock->progress($p)['by_status']['available'], 'commission' => $p->commission_type === 'flat' ? '$'.number_format((float) $p->commission_value, 0).' a lot' : (float) $p->commission_value.'% of the price',
            ])->values(),
        ]);
    }

    public function show(Request $request, int $project): Response
    {
        $user = $this->user($request);
        $model = $this->find($project, $user);

        return Inertia::render('areas/agent/project', [
            'project' => [...$model->only(['id', 'name', 'developer_name', 'suburb_name', 'state', 'description', 'hold_hours', 'max_holds_per_agent', 'paid_on_exchange_percent', 'commission_type', 'currency']),
                'kind' => Project::KINDS[$model->kind] ?? $model->kind, 'commission_value' => (float) $model->commission_value, 'completion_date' => $model->completion_date?->toDateString()],
            'lots' => $model->lots()->with(['stage', 'project'])->where('status', '!=', 'withdrawn')->get()->map(fn (Lot $l) => $l->toRow($user->id))->values(),
            'reservations' => $model->reservations()->with(['lot', 'agent'])->where('agent_user_id', $user->id)->latest('id')->get()->map(fn (Reservation $r) => $r->toRow())->values(),
            'documents' => $model->documents()->get()->map(fn (ProjectDocument $d) => ['id' => $d->id, 'title' => $d->title, 'url' => '/project-documents/'.$d->id])->values(),
        ]);
    }

    public function hold(Request $request, int $project, int $lot): RedirectResponse
    {
        $user = $this->user($request);
        $this->stock->hold($this->lot($project, $lot, $user), $user);

        return back()->with('status', 'Held for you. Reserve it before the hold ends.');
    }

    public function release(Request $request, int $project, int $lot): RedirectResponse
    {
        $user = $this->user($request);
        $this->stock->release($this->lot($project, $lot, $user), $user);

        return back()->with('status', 'Released.');
    }

    public function reserve(Request $request, int $project, int $lot): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'buyer_name' => ['required', 'string', 'max:120'], 'buyer_email' => ['required', 'email', 'max:190'], 'buyer_phone' => ['nullable', 'string', 'max:30'],
            'buyer_solicitor' => ['nullable', 'string', 'max:160'], 'foreign_buyer' => ['boolean'], 'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->stock->reserve($this->lot($project, $lot, $user), $user, $data);

        return back()->with('status', 'Reservation sent to the developer. The deposit is paid to the trust account or the developer\'s solicitor, not through '.Brand::name().'.');
    }

    private function lot(int $project, int $lot, User $user): Lot
    {
        return Lot::query()->with('project.agency')->where('project_id', $this->find($project, $user)->id)->findOrFail($lot);
    }

    private function find(int $project, User $user): Project
    {
        $model = Project::query()->with('agency')->where('agency_id', $this->agencyId())->findOrFail($project);
        abort_unless($this->stock->canSell($model, $user), 404);

        return $model;
    }

    private function agencyId(): int
    {
        $id = $this->current->id();
        abort_if($id === null, 403);

        return (int) $id;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
