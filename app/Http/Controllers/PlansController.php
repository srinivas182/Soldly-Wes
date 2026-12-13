<?php

namespace App\Http\Controllers;

use App\Domain\Agency\Models\Agency;
use App\Domain\Contact\Workspace\ContactAccess;
use App\Domain\Plans\FollowUpPlan;
use App\Domain\Plans\FollowUpPlans;
use App\Domain\Plans\PlanEnrolment;
use App\Domain\Plans\PlanLibrary;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Follow-up plans for agents (their own and the agency's) and for principals, who approve the
 * wording and switch plans on or off (Sprint 33.4).
 */
class PlansController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly FollowUpPlans $plans, private readonly ContactAccess $access) {}

    public static function routes(string $area): void
    {
        Route::get('plans', [self::class, 'index'])->defaults('area', $area)->name('plans.index');
        Route::post('plans', [self::class, 'store'])->middleware('throttle:30,1')->name('plans.store');
        Route::put('plans/{plan}', [self::class, 'update'])->whereNumber('plan')->middleware('throttle:60,1')->name('plans.update');
        Route::post('plans/{plan}/approve', [self::class, 'approve'])->whereNumber('plan')->name('plans.approve');
        Route::post('plans/{plan}/active', [self::class, 'active'])->whereNumber('plan')->name('plans.active');
        Route::delete('plans/{plan}', [self::class, 'destroy'])->whereNumber('plan')->name('plans.destroy');
        Route::post('contacts/{contact}/plans', [self::class, 'enrol'])->whereNumber('contact')->name('plans.enrol');
        Route::post('plan-enrolments/{enrolment}/stop', [self::class, 'stop'])->whereNumber('enrolment')->name('plans.stop');
    }

    public function index(Request $request, string $area): Response
    {
        $agency = $this->agency();
        $user = $this->authUser($request);
        $approver = $this->plans->canApprove($user, $agency->id);
        $list = $this->plans->visible($agency, $user, $area === 'agency' && $approver);
        $ids = $list->pluck('id');
        $active = PlanEnrolment::query()->whereIn('follow_up_plan_id', $ids)->where('status', 'active')->toBase()->selectRaw('follow_up_plan_id, count(*) as n')->groupBy('follow_up_plan_id')->pluck('n', 'follow_up_plan_id');
        $sent = DB::table('plan_sends')->join('plan_enrolments', 'plan_enrolments.id', '=', 'plan_sends.plan_enrolment_id')->whereIn('plan_enrolments.follow_up_plan_id', $ids)
            ->where('plan_sends.result', 'sent')->where('plan_sends.created_at', '>=', now()->subDays(30))->selectRaw('plan_enrolments.follow_up_plan_id as p, count(*) as n')->groupBy('p')->pluck('n', 'p');
        $owners = DB::table('users')->whereIn('id', $list->pluck('user_id')->filter())->pluck('name', 'id');

        return Inertia::render('areas/'.$area.'/plans', [
            'plans' => $list->map(fn (FollowUpPlan $p) => [
                'id' => $p->id, 'name' => $p->name, 'trigger' => $p->trigger, 'trigger_label' => PlanLibrary::TRIGGERS[$p->trigger] ?? $p->trigger, 'steps' => $p->steps,
                'active' => $p->active, 'approved' => $p->approved_at !== null, 'ready_made' => $p->key !== null, 'owner' => $p->user_id !== null ? ($owners[$p->user_id] ?? null) : null,
                'can_edit' => $this->canEdit($p, $user), 'on_plan' => (int) ($active[$p->id] ?? 0), 'sent_30' => (int) ($sent[$p->id] ?? 0),
                'preview' => $this->plans->preview($p),
            ])->values(),
            'triggers' => PlanLibrary::TRIGGERS,
            'can_approve' => $approver,
            'waiting' => $approver ? $list->filter(fn (FollowUpPlan $p) => $p->approved_at === null)->count() : 0,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->plans->save($this->agency(), $this->authUser($request), $this->data($request));

        return back()->with('status', $this->plans->canApprove($this->authUser($request), $this->agency()->id) ? 'Plan saved.' : 'Plan saved. It starts once your principal approves the wording.');
    }

    public function update(Request $request, int $plan): RedirectResponse
    {
        $model = $this->find($plan);
        $user = $this->authUser($request);
        abort_unless($this->canEdit($model, $user), 403);
        $this->plans->save($this->agency(), $user, $this->data($request), $model);

        return back()->with('status', $model->approved_at !== null ? 'Plan saved.' : 'Plan saved. It starts once your principal approves the wording.');
    }

    public function approve(Request $request, int $plan): RedirectResponse
    {
        $this->plans->approve($this->find($plan), $this->authUser($request));

        return back()->with('status', 'Approved. The plan starts with the next person it applies to.');
    }

    public function active(Request $request, int $plan): RedirectResponse
    {
        $model = $this->find($plan);
        abort_unless($this->canEdit($model, $this->authUser($request)), 403);
        $model->forceFill(['active' => $request->boolean('active')])->save();

        return back()->with('status', $model->active ? 'Plan switched on.' : 'Plan switched off. People on it stop at their next step.');
    }

    public function destroy(Request $request, int $plan): RedirectResponse
    {
        $model = $this->find($plan);
        abort_unless($model->key === null && $this->canEdit($model, $this->authUser($request)), 403);
        $model->delete();

        return back()->with('status', 'Plan deleted.');
    }

    public function enrol(Request $request, int $contact): RedirectResponse
    {
        $agency = $this->agency();
        $user = $this->authUser($request);
        $data = $request->validate(['plan_id' => ['required', 'integer']]);
        $model = $this->access->find($user, $agency, $contact);
        $plan = $this->plans->visible($agency, $user, $this->plans->canApprove($user, $agency->id))->firstWhere('id', (int) $data['plan_id']) ?? abort(404);
        abort_unless($plan->sends(), 422, 'This plan is off or waiting for approval.');
        $started = $this->plans->enrol($plan, $model, $user->id);

        return back()->with('status', $started !== null ? 'Added to '.$plan->name.'.' : 'They’re already on this plan, or finished it in the last month.');
    }

    public function stop(Request $request, int $enrolment): RedirectResponse
    {
        $agency = $this->agency();
        $model = PlanEnrolment::query()->with('contact')->where('agency_id', $agency->id)->findOrFail($enrolment);
        $this->access->find($this->authUser($request), $agency, $model->contact_id); // they must be able to see the person
        $this->plans->stop($model, 'Stopped by '.$this->authUser($request)->name);

        return back()->with('status', 'Stopped. Nothing more will be sent from this plan.');
    }

    /** @return array{name: string, trigger: string, steps: list<array<string, mixed>>} */
    private function data(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'trigger' => ['required', Rule::in(array_keys(PlanLibrary::TRIGGERS))],
            'steps' => ['required', 'array', 'min:1', 'max:'.FollowUpPlans::MAX_STEPS],
            'steps.*.type' => ['required', Rule::in(['email', 'sms', 'task', 'wait'])],
            'steps.*.subject' => ['nullable', 'string', 'max:150'],
            'steps.*.body' => ['nullable', 'string', 'max:5000'],
            'steps.*.title' => ['nullable', 'string', 'max:200'],
            'steps.*.days' => ['nullable', 'integer', 'min:1', 'max:400'],
            'steps.*.marketing' => ['nullable', 'boolean'],
        ]);

        /** @var list<array<string, mixed>> $steps */
        $steps = array_values($data['steps']);

        return ['name' => (string) $data['name'], 'trigger' => (string) $data['trigger'], 'steps' => $steps];
    }

    private function canEdit(FollowUpPlan $plan, User $user): bool
    {
        return $plan->user_id === $user->id || $this->plans->canApprove($user, $plan->agency_id);
    }

    private function find(int $id): FollowUpPlan
    {
        return FollowUpPlan::query()->where('agency_id', $this->agency()->id)->findOrFail($id);
    }

    private function agency(): Agency
    {
        return $this->current->get() ?? abort(404);
    }
}
