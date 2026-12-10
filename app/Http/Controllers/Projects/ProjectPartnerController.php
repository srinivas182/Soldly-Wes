<?php

namespace App\Http\Controllers\Projects;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Network\Projects\Models\DeveloperAccess;
use App\Domain\Network\Projects\Models\Lot;
use App\Domain\Network\Projects\Models\Project;
use App\Domain\Network\Projects\Models\ProjectDocument;
use App\Domain\Network\Projects\Models\Reservation;
use App\Domain\Network\Projects\ProjectStock;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The developer's own login to their projects (Sprint 18.4): progress, lots, reservations to accept,
 * exchanges and settlements to record, and documents. Nothing else in the network is visible.
 */
class ProjectPartnerController extends Controller
{
    public function __construct(private readonly ProjectStock $stock) {}

    public static function routes(): void
    {
        Route::get('project-partner/join/{token}', [self::class, 'join'])->name('project-partner.join');
        Route::post('project-partner/join/{token}/register', [self::class, 'register'])->middleware(['guest', 'throttle:public-forms'])->name('project-partner.register');
        Route::post('project-partner/join/{token}', [self::class, 'accept'])->middleware('auth')->name('project-partner.accept');
        Route::get('project-partner/join/{token}/continue', fn (string $token) => redirect('/project-partner/join/'.$token))->middleware('auth')->name('project-partner.continue');
        Route::middleware('auth')->group(function () {
            Route::get('project-partner', [self::class, 'index'])->name('project-partner.index');
            Route::get('project-partner/{project}', [self::class, 'show'])->whereNumber('project')->name('project-partner.show');
            Route::post('project-partner/{project}/reservations/{reservation}/{action}', [self::class, 'reservation'])->whereNumber(['project', 'reservation'])
                ->whereIn('action', ['accept', 'decline', 'exchange', 'settle'])->name('project-partner.reservation');
            Route::get('project-documents/{document}', [self::class, 'document'])->whereNumber('document')->name('project-documents.show');
        });
    }

    public function join(Request $request, string $token): Response
    {
        $access = DeveloperAccess::query()->with('project.agency')->where('token_hash', hash('sha256', $token))->first();
        abort_if($access === null, 404);
        $user = $request->user();

        return Inertia::render('project-partner/join', [
            'token' => $token, 'project' => $access->project->name, 'network' => $access->project->agency->name, 'email' => $access->email,
            'signed_in_as' => $user instanceof User ? $user->email : null, 'has_account' => User::query()->where('email', $access->email)->exists(),
        ]);
    }

    public function register(Request $request, string $token): RedirectResponse
    {
        $access = DeveloperAccess::query()->where('token_hash', hash('sha256', $token))->first();
        abort_if($access === null || User::query()->where('email', $access->email)->exists(), 404);
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'password' => ['required', 'confirmed', Password::defaults()]]);
        $user = User::query()->create(['name' => $data['name'], 'email' => $access->email, 'password' => Hash::make($data['password'])]);
        $user->forceFill(['email_verified_at' => now()])->save();
        Auth::login($user);
        $request->session()->regenerate();

        return $this->accept($request, $token);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $access = $this->stock->acceptInvite($token, $this->user($request));

        return redirect('/project-partner/'.$access->project_id)->with('status', 'Welcome. This is your project\'s sales progress.');
    }

    public function index(Request $request): Response
    {
        return Inertia::render('project-partner/index', [
            'projects' => $this->stock->developerProjects($this->user($request))->map(fn (Project $p) => ['id' => $p->id, 'name' => $p->name, 'progress' => $this->stock->progress($p)])->values(),
        ]);
    }

    public function show(Request $request, int $project): Response
    {
        $model = $this->find($project, $this->user($request));

        return Inertia::render('project-partner/show', [
            'project' => ['id' => $model->id, 'name' => $model->name, 'network' => $model->agency->name, 'status' => $model->status],
            'progress' => $this->stock->progress($model),
            'lots' => $model->lots()->with(['stage', 'holder', 'project'])->get()->map(fn (Lot $l) => $l->toRow(null, true))->values(),
            'reservations' => $model->reservations()->with(['lot', 'agent'])->latest('id')->get()->map(fn (Reservation $r) => $r->toRow())->values(),
            'documents' => $model->documents()->get()->map(fn (ProjectDocument $d) => ['id' => $d->id, 'title' => $d->title, 'url' => '/project-documents/'.$d->id])->values(),
        ]);
    }

    public function reservation(Request $request, int $project, int $reservation, string $action): RedirectResponse
    {
        $model = Reservation::query()->with(['lot', 'agent', 'project.agency'])->where('project_id', $this->find($project, $this->user($request))->id)->findOrFail($reservation);
        NetworkProjectsController::act($this->stock, $model, $action, $request, $this->user($request));

        return back()->with('status', 'Reservation updated.');
    }

    /** Documents: for the developer, the network's principals and admins, and agents who can sell the project. */
    public function document(Request $request, int $document): StreamedResponse
    {
        $doc = ProjectDocument::query()->findOrFail($document);
        $project = Project::query()->with('agency')->findOrFail($doc->project_id);
        $user = $this->user($request);
        $staff = AgencyMembership::query()->where('agency_id', $project->agency_id)->where('user_id', $user->id)->where('status', 'active')
            ->whereIn('role', [AgencyRole::Principal->value, AgencyRole::Admin->value])->exists();
        abort_unless($staff || $this->stock->isDeveloper($project, $user) || $this->stock->canSell($project, $user), 404);

        return Storage::disk('local')->download($doc->path, $doc->title.'.'.pathinfo($doc->path, PATHINFO_EXTENSION));
    }

    private function find(int $project, User $user): Project
    {
        $model = Project::query()->with('agency')->findOrFail($project);
        abort_unless($this->stock->isDeveloper($model, $user), 404);

        return $model;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
