<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Agency\Models\Agency;
use App\Domain\AgentTools\AgentTools;
use App\Domain\AgentTools\HqControls;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Newsletter\NewsletterTemplates;
use App\Domain\Plans\PlanLibrary;
use App\Domain\Shared\Settings\Settings;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** HQ: tool defaults per plan, prices and thresholds, sending health, switch-offs, usage and revenue (Sprint 33.9). */
class AgentToolsController extends Controller
{
    public function __construct(private readonly HqControls $hq, private readonly Settings $settings) {}

    public static function routes(): void
    {
        Route::get('agent-tools', [self::class, 'index'])->name('agent-tools.index');
        Route::put('agent-tools/defaults', [self::class, 'defaults'])->name('agent-tools.defaults');
        Route::put('agent-tools/prices', [self::class, 'prices'])->name('agent-tools.prices');
        Route::post('agent-tools/switch-off', [self::class, 'switchOff'])->name('agent-tools.switch-off');
        Route::post('agent-tools/switch-on/{suspension}', [self::class, 'switchOn'])->whereNumber('suspension')->name('agent-tools.switch-on');
        Route::post('agent-tools/sending/{agency}', [self::class, 'sending'])->whereNumber('agency')->name('agent-tools.sending');
    }

    public function index(Request $request): Response
    {
        $period = is_string($request->query('month')) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $request->query('month')) === 1 ? $request->query('month') : now('Australia/Sydney')->format('Y-m');

        return Inertia::render('admin/agent-tools', [
            'tools' => array_map(fn (string $label) => Brand::text($label), [...AgentTools::TOOLS, ...AgentTools::PLAN_FEATURES]), // plan-only features too (Sprint 38.2)
            'plans' => [...AgencyPlan::query()->orderBy('id')->get(['slug', 'name'])->map(fn ($p) => ['slug' => (string) $p->slug, 'name' => (string) $p->name])->all(), ['slug' => 'none', 'name' => 'No plan (set up by hand)']],
            'off_by_plan' => (array) $this->settings->get('agent_tools.off_by_plan', []),
            'library' => ['plans' => array_map(fn ($p) => $p['name'], PlanLibrary::plans()), 'plans_off' => (array) $this->settings->get('plans.library_off', []),
                'templates' => array_map(fn ($t) => $t['name'], NewsletterTemplates::library()), 'templates_off' => (array) $this->settings->get('newsletters.templates_off', [])],
            'prices' => ['number_cents' => (int) $this->settings->get('messaging.number_cents', 0), ...$this->hq->thresholds()],
            'health' => $this->hq->health(),
            'switched_off' => DB::table('tool_suspensions')->leftJoin('users', 'users.id', '=', 'tool_suspensions.user_id')->join('agencies', 'agencies.id', '=', 'tool_suspensions.agency_id')
                ->whereNull('tool_suspensions.lifted_at')->get(['tool_suspensions.id', 'agencies.name as agency', 'users.name as agent', 'tool_suspensions.reason', 'tool_suspensions.created_at'])
                ->map(fn ($r) => (array) $r)->values(),
            'period' => $period,
            'usage' => $this->hq->usage($period),
        ]);
    }

    public function defaults(Request $request): RedirectResponse
    {
        $d = $request->validate(['off_by_plan' => ['array'], 'off_by_plan.*' => ['array'], 'off_by_plan.*.*' => [Rule::in([...array_keys(AgentTools::TOOLS), ...array_keys(AgentTools::PLAN_FEATURES)])],
            'plans_off' => ['array'], 'plans_off.*' => [Rule::in(array_keys(PlanLibrary::plans()))], 'templates_off' => ['array'], 'templates_off.*' => [Rule::in(array_keys(NewsletterTemplates::library()))]]);
        $this->settings->set('agent_tools.off_by_plan', array_map(fn ($l) => array_values((array) $l), (array) ($d['off_by_plan'] ?? [])));
        $this->settings->set('plans.library_off', array_values((array) ($d['plans_off'] ?? [])));
        $this->settings->set('newsletters.templates_off', array_values((array) ($d['templates_off'] ?? [])));

        return back()->with('status', 'Plan settings saved. Agencies can switch a tool off for their team, but never turn on what their plan leaves out.');
    }

    public function prices(Request $request): RedirectResponse
    {
        $d = $request->validate(['number_cents' => ['required', 'integer', 'min:0', 'max:10000'], 'unsubscribe_percent' => ['required', 'numeric', 'min:0.1', 'max:20'], 'complaint_percent' => ['required', 'numeric', 'min:0.01', 'max:5']]);
        $this->settings->set('messaging.number_cents', (int) $d['number_cents']);
        $this->settings->set('health.unsubscribe_percent', (float) $d['unsubscribe_percent']);
        $this->settings->set('health.complaint_percent', (float) $d['complaint_percent']);

        return back()->with('status', 'Prices and limits saved.');
    }

    public function switchOff(Request $request): RedirectResponse
    {
        $d = $request->validate(['agency_id' => ['required', 'integer'], 'user_id' => ['nullable', 'integer'], 'reason' => ['required', 'string', 'max:300']]);
        $agency = Agency::query()->findOrFail((int) $d['agency_id']);
        $agent = isset($d['user_id']) ? User::query()->findOrFail((int) $d['user_id']) : null;
        $this->hq->switchOff($agency, $agent, (string) $d['reason'], $this->authUser($request));

        return back()->with('status', ($agent !== null ? $agent->name : $agency->name).'’s agent tools are switched off.');
    }

    public function switchOn(Request $request, int $suspension): RedirectResponse
    {
        $this->hq->switchOn($suspension, $this->authUser($request));

        return back()->with('status', 'Switched back on.');
    }

    public function sending(Request $request, int $agency): RedirectResponse
    {
        $d = $request->validate(['paused' => ['required', 'boolean'], 'reason' => ['nullable', 'string', 'max:300']]);
        $this->hq->setSending(Agency::query()->findOrFail($agency), (bool) $d['paused'], $d['reason'] ?? ('Paused by '.Brand::name().'.'), $this->authUser($request));

        return back()->with('status', $d['paused'] ? 'Email marketing paused for the agency.' : 'Email marketing resumed.');
    }
}
