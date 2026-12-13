<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Ads\AdCampaign;
use App\Domain\Agency\Models\Agency;
use App\Domain\AgentTools\AgentLeaving;
use App\Domain\AgentTools\AgentTools;
use App\Domain\Performance\Kpis;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Site\AgentSitePublishing;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The principal's "Agent tools" page: switches, limits, approvals, oversight and leavers (Sprint 33.9). */
class AgentToolsController extends Controller
{
    public function __construct(private readonly AgentTools $tools, private readonly CurrentAgency $current) {}

    public static function routes(): void
    {
        Route::get('agent-tools', [self::class, 'index'])->name('agent-tools.index');
        Route::put('agent-tools/switch', [self::class, 'switch'])->name('agent-tools.switch');
        Route::put('agent-tools/controls', [self::class, 'controls'])->name('agent-tools.controls');
        Route::post('agent-tools/leave', [self::class, 'leave'])->middleware('throttle:10,1')->name('agent-tools.leave');
        Route::post('agent-tools/exports/{request}', [self::class, 'export'])->whereNumber('request')->name('agent-tools.export');
    }

    public function index(Request $request, Kpis $kpis): Response
    {
        $agency = $this->agency($request);
        $month = now('Australia/Sydney');
        $team = User::query()->whereIn('id', DB::table('agency_user')->where('agency_id', $agency->id)->where('status', 'active')->select('user_id'))->orderBy('name')->get();
        $overrides = DB::table('agent_tool_settings')->where('agency_id', $agency->id)->get(['user_id', 'tool', 'enabled']);
        $from = $month->copy()->startOfMonth()->utc();
        $controls = $this->tools->controls($agency->id);

        return Inertia::render('areas/agency/agent-tools', [
            'tools' => AgentTools::TOOLS,
            'everyone' => collect(AgentTools::TOOLS)->map(function ($l, $tool) use ($overrides) {
                $row = $overrides->first(fn ($o) => $o->user_id === null && $o->tool === $tool);

                return $row !== null ? (bool) $row->enabled : null;
            })->all(),
            'defaults' => collect(AgentTools::TOOLS)->map(fn ($l, $tool) => $this->tools->planDefault($agency->id, $tool))->all(),
            'team' => $team->map(function (User $u) use ($agency, $overrides, $from, $kpis) {
                $card = $kpis->actual($agency->id, $u->id, $from, now());

                return [
                    'id' => $u->id, 'name' => $u->name, 'role' => $u->roleIn($agency->id)?->value,
                    'overrides' => $overrides->where('user_id', $u->id)->mapWithKeys(fn ($o) => [$o->tool => (bool) $o->enabled])->all(),
                    'effective' => $this->tools->forUser($agency->id, $u->id),
                    'switched_off' => $this->tools->suspended($agency->id, $u->id),
                    'overview' => [
                        'open_deals' => DB::table('pipeline_deals')->where('agency_id', $agency->id)->where('agent_id', $u->id)->whereNotIn('stage', ['lost', 'settled'])->count(),
                        'on_plans' => DB::table('plan_enrolments')->where('agency_id', $agency->id)->where('agent_id', $u->id)->where('status', 'active')->count(),
                        'bookings_week' => DB::table('bookings')->where('agency_id', $agency->id)->where('user_id', $u->id)->where('status', 'booked')->whereBetween('starts_at', [now(), now()->addDays(7)])->count(),
                        'ad_spend' => intdiv((int) AdCampaign::query()->where('agency_id', $agency->id)->where('user_id', $u->id)->get()->sum(fn (AdCampaign $a) => (int) ($a->results['spend_cents'] ?? 0)), 100),
                        'listings' => $card['listings'], 'sales' => $card['sales'], 'appraisals' => $card['appraisals'], 'calls' => $card['calls'],
                    ],
                ];
            })->values(),
            'controls' => ['ad_budget_per_agent' => $controls->ad_budget_per_agent_cents !== null ? intdiv($controls->ad_budget_per_agent_cents, 100) : null, 'texts_per_agent' => $controls->texts_per_agent,
                'spend_without_approval' => $controls->spend_without_approval, 'newsletter_approval' => $controls->newsletter_approval, 'sending_paused' => $controls->sending_paused_reason],
            'locks' => ['website' => (string) $agency->agent_site_lock, 'website_approval' => (bool) $agency->agent_site_approval, 'contact_sharing' => (string) $agency->contact_sharing],
            'waiting' => [
                'ads' => AdCampaign::query()->where('agency_id', $agency->id)->where('status', 'waiting')->count(),
                'newsletters' => DB::table('newsletters')->where('agency_id', $agency->id)->where('status', 'waiting')->count(),
                'plans' => DB::table('follow_up_plans')->where('agency_id', $agency->id)->whereNull('approved_at')->count(),
                'websites' => app(AgentSitePublishing::class)->waiting($agency)->count(),
            ],
            'exports' => DB::table('contact_export_requests')->join('users', 'users.id', '=', 'contact_export_requests.user_id')->where('contact_export_requests.agency_id', $agency->id)
                ->where('contact_export_requests.status', 'waiting')->get(['contact_export_requests.id', 'users.name', 'contact_export_requests.created_at'])
                ->map(fn ($r) => ['id' => (int) $r->id, 'name' => (string) $r->name, 'at' => (string) $r->created_at])->values(),
        ]);
    }

    public function switch(Request $request): RedirectResponse
    {
        $agency = $this->agency($request);
        $d = $request->validate(['tool' => ['required', Rule::in(array_keys(AgentTools::TOOLS))], 'user_id' => ['nullable', 'integer'], 'value' => ['required', Rule::in(['on', 'off', 'default'])]]);
        $agent = isset($d['user_id']) ? User::query()->findOrFail((int) $d['user_id']) : null;
        abort_if($agent !== null && $agent->roleIn($agency->id) === null, 404);
        $this->tools->set($agency, $agent, (string) $d['tool'], $d['value'] === 'default' ? null : $d['value'] === 'on', $this->authUser($request));

        return back()->with('status', 'Saved.');
    }

    public function controls(Request $request): RedirectResponse
    {
        $agency = $this->agency($request);
        $d = $request->validate([
            'ad_budget_per_agent' => ['nullable', 'integer', 'min:0', 'max:100000'], 'texts_per_agent' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'spend_without_approval' => ['array'], 'spend_without_approval.*' => ['integer'], 'newsletter_approval' => ['boolean'],
        ]);
        $members = DB::table('agency_user')->where('agency_id', $agency->id)->where('status', 'active')->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        $this->tools->saveControls($agency, [
            'ad_budget_per_agent_cents' => isset($d['ad_budget_per_agent']) ? (int) $d['ad_budget_per_agent'] * 100 : null,
            'texts_per_agent' => isset($d['texts_per_agent']) ? (int) $d['texts_per_agent'] : null,
            'spend_without_approval' => json_encode(array_values(array_intersect(array_map('intval', (array) ($d['spend_without_approval'] ?? [])), $members))),
            'newsletter_approval' => (bool) ($d['newsletter_approval'] ?? false),
        ], $this->authUser($request));

        return back()->with('status', 'Limits and approvals saved.');
    }

    public function leave(Request $request, AgentLeaving $leaving): RedirectResponse
    {
        $agency = $this->agency($request);
        $d = $request->validate(['leaving' => ['required', 'integer'], 'to' => ['required', 'integer', 'different:leaving']], ['to.different' => 'Choose someone else to take over.']);
        $who = User::query()->findOrFail((int) $d['leaving']);
        $moved = $leaving->handOver($agency, $who, User::query()->findOrFail((int) $d['to']), $this->authUser($request));

        return back()->with('status', "{$who->name} has left the team. Moved: {$moved['contacts']} contacts, {$moved['deals']} deals, {$moved['listings']} listings, {$moved['people_on_plans']} people on plans.");
    }

    public function export(Request $request, AgentLeaving $leaving): RedirectResponse
    {
        $d = $request->validate(['approve' => ['required', 'boolean']]);
        $leaving->decideExport($this->agency($request), (int) $request->route('request'), (bool) $d['approve'], $this->authUser($request));

        return back()->with('status', $d['approve'] ? 'Approved. They can download their private contacts once.' : 'Refused.');
    }

    private function agency(Request $request): Agency
    {
        $agency = $this->current->get() ?? abort(404);
        abort_unless($this->tools->isManager($this->authUser($request), $agency->id), 403);

        return $agency;
    }
}
