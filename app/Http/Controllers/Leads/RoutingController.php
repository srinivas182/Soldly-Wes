<?php

namespace App\Http\Controllers\Leads;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\Office;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Leads\AgencyAppraisals;
use App\Domain\Leads\LeadRouter;
use App\Domain\Leads\Models\AgentSetting;
use App\Domain\Leads\Models\LeadAssignment;
use App\Domain\Leads\Models\LeadContext;
use App\Domain\Leads\Models\LeadRoutingRule;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lead routing for the agency (Sprint 11.1): each agent's office, territory, types, availability,
 * cover and cap; the agency's rules in order with a tester; recent leads with who got them and why;
 * and lead reports by source and agent.
 */
class RoutingController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly LeadRouter $router, private readonly AuditLogger $audit) {}

    public function show(): Response
    {
        $agency = $this->agency();
        $agents = $this->router->agents($agency);
        $since = now()->subDays(30);
        $assignments = LeadAssignment::query()->with('user')->where('agency_id', $agency->id)->where('assigned_at', '>=', $since)->latest('id')->get();
        $minutes = fn ($rows) => ($r = $rows->filter(fn (LeadAssignment $a) => $a->first_reply_at !== null)->map(fn (LeadAssignment $a) => (int) $a->assigned_at->diffInMinutes($a->first_reply_at))->sort()->values())->isEmpty() ? null : (int) $r[intdiv($r->count(), 2)];
        $suburbIds = $agents->flatMap(fn (AgentSetting $s) => $s->suburbs->pluck('id'))->merge(LeadRoutingRule::query()->where('agency_id', $agency->id)->pluck('suburb_ids')->flatten())->filter()->unique();
        $suburbs = Suburb::query()->whereIn('id', $suburbIds)->get()->keyBy('id');

        return Inertia::render('areas/agency/routing', [
            'agents' => $agents->map(fn (AgentSetting $s) => [
                'user_id' => $s->user_id,
                'name' => $s->user->name,
                'office_id' => $s->office_id,
                'suburbs' => $s->suburbs->map(fn (Suburb $x) => ['id' => $x->id, 'label' => $x->label()])->values(),
                'property_types' => $s->property_types ?? [],
                'working' => $s->working,
                'away_until' => $s->away_until?->toDateString(),
                'cover_user_id' => $s->cover_user_id,
                'lead_cap' => $s->lead_cap,
                'available' => $s->available(),
            ])->values(),
            'rules' => LeadRoutingRule::query()->where('agency_id', $agency->id)->orderBy('priority')->orderBy('id')->get()->map(fn (LeadRoutingRule $r) => [
                'id' => $r->id, 'name' => $r->name, 'priority' => $r->priority, 'sources' => $r->sources ?? [], 'property_types' => $r->property_types ?? [],
                'suburbs' => collect($r->suburb_ids ?? [])->map(fn ($id) => $suburbs->get((int) $id))->filter()->map(fn (Suburb $x) => ['id' => $x->id, 'label' => $x->label()])->values(),
                'min_price' => $r->min_price, 'max_price' => $r->max_price, 'user_ids' => array_map('intval', $r->user_ids), 'active' => $r->active,
            ])->values(),
            'offices' => Office::query()->where('agency_id', $agency->id)->orderBy('name')->get(['id', 'name']),
            'sources' => LeadContext::SOURCES,
            'property_types' => config('leads.property_types'),
            'reply_minutes' => (int) config('leads.reply_minutes'),
            'recent' => $assignments->take(40)->map(fn (LeadAssignment $a) => [
                'id' => $a->id, 'type' => $a->lead_type, 'lead_id' => $a->lead_id, 'source' => LeadContext::SOURCES[$a->source] ?? $a->source, 'agent' => $a->user->name,
                'rule' => $a->rule, 'reason' => $a->reason, 'assigned' => $a->assigned_at->setTimezone('Australia/Sydney')->format('j M g:ia'),
                'state' => $a->moved_at !== null ? 'Moved on' : ($a->first_reply_at !== null ? 'Replied in '.max(1, (int) $a->assigned_at->diffInMinutes($a->first_reply_at)).' min' : ($a->due_at->isPast() ? 'Overdue' : 'Waiting')),
            ])->values(),
            'by_source' => $assignments->groupBy('source')->map(fn ($rows, $source) => ['label' => LeadContext::SOURCES[$source] ?? $source, 'leads' => $rows->count(), 'median_minutes' => $minutes($rows), 'moved' => $rows->whereNotNull('moved_at')->count()])->values(),
            'by_agent' => $assignments->groupBy('user_id')->map(fn ($rows) => ['label' => (string) $rows->first()?->user->name, 'leads' => $rows->count(), 'median_minutes' => $minutes($rows), 'moved' => $rows->whereNotNull('moved_at')->count()])->values(),
            'can_edit' => $this->current->role()?->canManageTeam() === true,
            // Appraisal requests sent to the agency on the main site (Sprint 29.6).
            'appraisal_sharing' => ['mode' => $agency->appraisal_sharing, 'agent_id' => $agency->appraisal_agent_id, 'options' => AgencyAppraisals::SHARING],
        ]);
    }

    public function agent(Request $request, int $user): RedirectResponse
    {
        $this->editor();
        $agency = $this->agency();
        abort_unless($agency->members()->whereKey($user)->exists(), 404);
        $data = $this->validateSettings($request, $agency);
        $this->saveSettings($agency, $user, $data, $request->user());

        return back()->with('status', 'Saved.');
    }

    public function appraisals(Request $request): RedirectResponse
    {
        $this->editor();
        $agency = $this->agency();
        $members = $agency->members()->pluck('users.id')->map(fn ($v) => (int) $v)->all();
        $data = $request->validate([
            'mode' => ['required', Rule::in(array_keys(AgencyAppraisals::SHARING))],
            'agent_id' => ['nullable', 'required_if:mode,named', 'integer', Rule::in($members)],
        ], ['agent_id.required_if' => 'Choose the agent who gets them.']);
        $before = $agency->only(['appraisal_sharing', 'appraisal_agent_id']);
        $agency->forceFill(['appraisal_sharing' => $data['mode'], 'appraisal_agent_id' => $data['mode'] === 'named' ? (int) $data['agent_id'] : null])->save();
        $this->audit->log('agency.appraisal_sharing_updated', $agency, $before, $agency->only(['appraisal_sharing', 'appraisal_agent_id']), $request->user());

        return back()->with('status', 'Saved.');
    }

    public function rules(Request $request): RedirectResponse
    {
        $this->editor();
        $agency = $this->agency();
        $members = $agency->members()->pluck('users.id')->map(fn ($v) => (int) $v)->all();
        $data = $request->validate([
            'rules' => ['present', 'array', 'max:30'],
            'rules.*.name' => ['required', 'string', 'max:80'],
            'rules.*.sources' => ['array'], 'rules.*.sources.*' => [Rule::in(array_keys(LeadContext::SOURCES))],
            'rules.*.property_types' => ['array'], 'rules.*.property_types.*' => [Rule::in(array_keys((array) config('leads.property_types')))],
            'rules.*.suburb_ids' => ['array', 'max:200'], 'rules.*.suburb_ids.*' => ['integer', 'exists:suburbs,id'],
            'rules.*.min_price' => ['nullable', 'integer', 'min:0'], 'rules.*.max_price' => ['nullable', 'integer', 'min:0'],
            'rules.*.user_ids' => ['required', 'array', 'min:1'], 'rules.*.user_ids.*' => ['integer', Rule::in($members)],
            'rules.*.active' => ['boolean'],
        ], ['rules.*.user_ids.required' => 'Choose who gets these leads.']);
        DB::transaction(function () use ($agency, $data): void {
            LeadRoutingRule::query()->where('agency_id', $agency->id)->delete();
            foreach (array_values((array) $data['rules']) as $i => $r) {
                LeadRoutingRule::query()->create(['agency_id' => $agency->id, 'priority' => ($i + 1) * 10, 'name' => $r['name'], 'sources' => $r['sources'] ?? [],
                    'property_types' => $r['property_types'] ?? [], 'suburb_ids' => array_map('intval', $r['suburb_ids'] ?? []), 'min_price' => $r['min_price'] ?? null,
                    'max_price' => $r['max_price'] ?? null, 'user_ids' => array_map('intval', $r['user_ids']), 'active' => (bool) ($r['active'] ?? true)]);
            }
        });
        $this->audit->log('lead_routing.rules_saved', $agency, [], ['rules' => count((array) $data['rules'])], $request->user() instanceof User ? $request->user() : null);

        return back()->with('status', 'Routing rules saved.');
    }

    /** Who would get a sample lead under the rules as saved, and why. */
    public function test(Request $request): JsonResponse
    {
        $agency = $this->agency();
        $data = $request->validate([
            'source' => ['required', Rule::in(array_keys(LeadContext::SOURCES))],
            'suburb_id' => ['nullable', 'integer', 'exists:suburbs,id'],
            'property_type' => ['nullable', Rule::in(array_keys((array) config('leads.property_types')))],
            'price' => ['nullable', 'integer', 'min:0'],
        ]);
        $decision = $this->router->decide($agency, new LeadContext((string) $data['source'], isset($data['suburb_id']) ? (int) $data['suburb_id'] : null, $data['property_type'] ?? null,
            isset($data['price']) ? (int) $data['price'] : null));

        return response()->json($decision === null ? ['agent' => null, 'reason' => 'Nobody in the team could take it.'] : ['agent' => $decision['user']->name, 'rule' => $decision['rule'], 'reason' => $decision['reason']]);
    }

    /** An agent sets their own availability and cover. */
    public function availability(Request $request): RedirectResponse
    {
        $agency = $this->agency();
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $members = $agency->members()->pluck('users.id')->map(fn ($v) => (int) $v)->all();
        $data = $request->validate([
            'working' => ['required', 'boolean'],
            'away_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'cover_user_id' => ['nullable', 'integer', Rule::in(array_values(array_diff($members, [$user->id])))],
        ]);
        $setting = AgentSetting::query()->firstOrNew(['agency_id' => $agency->id, 'user_id' => $user->id]);
        $setting->fill(['working' => (bool) $data['working'], 'away_until' => $data['away_until'] ?? null, 'cover_user_id' => $data['cover_user_id'] ?? null])->save();

        return back()->with('status', $data['working'] ? 'You are taking leads.' : 'Your leads go to '.($setting->cover_user_id !== null ? 'your cover' : 'the rest of the team').' while you are away.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSettings(Request $request, Agency $agency): array
    {
        $members = $agency->members()->pluck('users.id')->map(fn ($v) => (int) $v)->all();

        return $request->validate([
            'office_id' => ['nullable', 'integer', Rule::exists('offices', 'id')->where('agency_id', $agency->id)],
            'suburb_ids' => ['array', 'max:200'], 'suburb_ids.*' => ['integer', 'exists:suburbs,id'],
            'property_types' => ['array'], 'property_types.*' => [Rule::in(array_keys((array) config('leads.property_types')))],
            'working' => ['required', 'boolean'],
            'away_until' => ['nullable', 'date_format:Y-m-d'],
            'cover_user_id' => ['nullable', 'integer', Rule::in($members)],
            'lead_cap' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function saveSettings(Agency $agency, int $userId, array $data, mixed $by): void
    {
        $setting = AgentSetting::query()->firstOrNew(['agency_id' => $agency->id, 'user_id' => $userId]);
        $setting->fill([
            'office_id' => $data['office_id'] ?? null, 'property_types' => $data['property_types'] ?? [], 'working' => (bool) $data['working'],
            'away_until' => $data['away_until'] ?? null, 'cover_user_id' => ($data['cover_user_id'] ?? null) === $userId ? null : ($data['cover_user_id'] ?? null),
            'lead_cap' => $data['lead_cap'] ?? null,
        ])->save();
        $setting->suburbs()->sync(array_map('intval', $data['suburb_ids'] ?? []));
        $this->audit->log('lead_routing.agent_saved', $agency, [], ['user' => $userId], $by instanceof User ? $by : null);
    }

    private function editor(): void
    {
        abort_unless($this->current->role()?->canManageTeam() === true, 403);
    }

    private function agency(): Agency
    {
        return Agency::query()->findOrFail($this->current->id());
    }
}
