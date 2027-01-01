<?php

namespace App\Http\Controllers\Leads;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\Office;
use App\Domain\Agent\Models\Task;
use App\Domain\Authorities\Models\ListingAuthority;
use App\Domain\Contact\Models\Contact;
use App\Domain\Copilot\Transcribe\Transcriber;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\Message;
use App\Domain\Leads\Models\Appraisal;
use App\Domain\Leads\Models\LeadAssignment;
use App\Domain\Leads\Models\LeadContext;
use App\Domain\Leads\Models\PipelineActivity;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Models\PipelineView;
use App\Domain\Leads\NextSteps;
use App\Domain\Leads\Pipeline;
use App\Domain\Leads\SellerLeads;
use App\Domain\PropertyCard\AgentCards;
use App\Domain\PropertyCard\CardChoices;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\PropertyCards;
use App\Domain\Proposals\Models\Proposal;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The seller pipeline (Sprints 11.1 and 11.2): the board and list with the commission forecast,
 * each prospect with its activities and appraisals, stages, and handing a prospect on. Agents see
 * their own prospects; principals and admins see the agency's.
 */
class DealsController extends Controller
{
    public function __construct(protected readonly CurrentAgency $current, protected readonly SellerLeads $leads) {}

    public static function routes(string $area): void
    {
        Route::get('pipeline', [static::class, 'index'])->defaults('area', $area)->name('pipeline.index');
        Route::post('pipeline', [static::class, 'store'])->defaults('area', $area)->middleware('throttle:60,1')->name('pipeline.store');
        Route::get('pipeline/{deal}', [static::class, 'show'])->defaults('area', $area)->whereNumber('deal')->name('pipeline.show');
        Route::put('pipeline/{deal}', [static::class, 'update'])->defaults('area', $area)->whereNumber('deal')->name('pipeline.update');
        Route::post('pipeline/{deal}/stage', [static::class, 'stage'])->defaults('area', $area)->whereNumber('deal')->name('pipeline.stage');
        Route::post('pipeline/{deal}/activities', [static::class, 'activity'])->defaults('area', $area)->whereNumber('deal')->middleware('throttle:60,1')->name('pipeline.activity');
        Route::post('pipeline/{deal}/appraisals', [static::class, 'bookAppraisal'])->defaults('area', $area)->whereNumber('deal')->name('pipeline.appraisal');
        Route::post('pipeline/{deal}/appraisals/{appraisal}', [static::class, 'completeAppraisal'])->defaults('area', $area)->whereNumber('deal')->whereNumber('appraisal')->name('pipeline.appraisal.complete');
        Route::post('pipeline/{deal}/property-card', [static::class, 'startPropertyCard'])->defaults('area', $area)->whereNumber('deal')->middleware('throttle:20,1')->name('pipeline.property-card'); // Sprint 72.8
        Route::post('pipeline/{deal}/contacted', [static::class, 'contacted'])->defaults('area', $area)->whereNumber('deal')->name('pipeline.contacted');
        Route::put('pipeline/{deal}/next-step', [static::class, 'nextStep'])->defaults('area', $area)->whereNumber('deal')->name('pipeline.next-step'); // Sprint 50.3
        Route::post('pipeline/views', [static::class, 'saveView'])->defaults('area', $area)->middleware('throttle:30,1')->name('pipeline.views.store'); // Sprint 50.9
        Route::delete('pipeline/views/{view}', [static::class, 'deleteView'])->defaults('area', $area)->whereNumber('view')->name('pipeline.views.destroy');
        Route::post('pipeline/{deal}/call-outcome', [static::class, 'callOutcome'])->defaults('area', $area)->whereNumber('deal')->name('pipeline.call-outcome'); // Sprint 50.8
        if ($area === 'agency') {
            Route::put('pipeline/next-steps', [static::class, 'nextStepDefaults'])->defaults('area', $area)->name('pipeline.next-steps'); // Sprint 50.6
        }
    }

    public function index(Request $request): Response|RedirectResponse
    {
        $area = $this->area($request);
        // Sprint 54.4 (owner, 23 Dec 2026): "Make a seller prospect" twice opens the one already made.
        if ($request->filled('contact') && ($open = $this->openDealFor($request, $request->integer('contact'))) !== null) {
            return redirect("/{$area}/pipeline/{$open->id}")->with('status', "{$open->name} is already in the pipeline.");
        }
        $query = $this->scope($request)->with(['agent']);
        $filters = $request->validate([
            'agent' => ['nullable', 'integer'], 'office' => ['nullable', 'integer'], 'source' => ['nullable', Rule::in(LeadContext::DEAL_SOURCES)],
            'view' => ['nullable', Rule::in(['board', 'list'])], 'closed' => ['nullable', 'boolean'],
            'preset' => ['nullable', Rule::in(array_keys(self::PRESETS))], // built-in views (Sprint 50.9)
        ]);
        if (isset($filters['preset'])) {
            $this->preset($query, (string) $filters['preset']);
        }
        if (isset($filters['agent']) && $area === 'agency') {
            $query->where('agent_id', (int) $filters['agent']);
        }
        if (isset($filters['office'])) {
            $query->where('office_id', (int) $filters['office']);
        }
        if (isset($filters['source'])) {
            $query->where('source', (string) $filters['source']);
        }
        $forecast = app(Pipeline::class)->forecast(clone $query);
        if (! ($filters['closed'] ?? false)) {
            $query->where(fn (Builder $q) => $q->whereNotIn('stage', ['lost', 'settled'])->orWhere('stage_changed_at', '>=', now()->subDays(30)));
        }
        $agencyId = (int) $this->current->id();

        return Inertia::render('pipeline/index', [
            'area' => $area,
            'deals' => $query->with('appraisalQr')->orderByRaw('next_action_at is null')->orderBy('next_action_at')->latest('id')->limit(500)->get()->map(fn (PipelineDeal $d) => [
                'id' => $d->id, 'name' => $d->name, 'phone' => $d->phone, 'address' => $d->address, 'stage' => $d->stage, 'agent' => $d->agent?->name, 'source' => $d->sourceLabel(),
                'expected_price' => $d->expected_price, 'commission' => $d->commissionCents(), 'next_action' => $d->next_action,
                'next_action_at' => $d->next_action_at?->setTimezone('Australia/Sydney')->format('D j M'), 'overdue' => $d->next_action_at !== null && $d->next_action_at->isPast(),
            ])->values(),
            'stages' => PipelineDeal::STAGES,
            'copilotVoice' => app(Transcriber::class)->available(),
            'forecast' => $forecast,
            'filters' => $filters,
            'agents' => $area === 'agency' ? Agency::query()->findOrFail($agencyId)->members()->orderBy('name')->get(['users.id', 'users.name']) : [],
            'offices' => Office::query()->where('agency_id', $agencyId)->orderBy('name')->get(['id', 'name']),
            'sources' => LeadContext::dealSources(), // seller prospects only (Sprint 24.1)
            'property_types' => config('leads.property_types'),
            'presets' => self::PRESETS,
            'views' => PipelineView::query()->where('agency_id', $agencyId)->where(fn (Builder $q) => $q->whereNull('user_id')->orWhere('user_id', $this->user($request)->id))
                ->orderByRaw('user_id is null desc')->orderBy('name')->get()->map(fn (PipelineView $v) => ['id' => $v->id, 'name' => $v->name, 'filters' => $v->filters, 'agency' => $v->user_id === null])->values(),
            'canShareViews' => in_array($this->current->role(), [AgencyRole::Principal, AgencyRole::Admin], true),
            'prefill' => $this->prefill($request), // "Make a seller prospect" from a contact or conversation (Sprint 50.1)
            'panel' => fn () => $this->panel($request), // the side panel for ?deal= (Sprint 50.3)
            'nextSteps' => $area === 'agency' && in_array($this->current->role(), [AgencyRole::Principal, AgencyRole::Admin], true)
                ? app(NextSteps::class)->for(Agency::query()->find($agencyId)) : null, // Sprint 50.6
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'email' => ['nullable', 'email', 'max:190'], 'phone' => ['nullable', 'string', 'max:32'],
            'address' => ['required', 'string', 'max:200'], 'suburb_id' => ['nullable', 'integer', 'exists:suburbs,id'],
            'property_type' => ['nullable', Rule::in(array_keys((array) config('leads.property_types')))], 'expected_price' => ['nullable', 'integer', 'min:0'],
            'source' => ['nullable', Rule::in(['manual', 'referral'])], 'message' => ['nullable', 'string', 'max:2000'],
            'contact_id' => ['nullable', 'integer'],
            'stage' => ['nullable', Rule::in(array_diff(array_keys(PipelineDeal::STAGES), ['lost', 'settled']))], // "+ Add" in a column (Sprint 50.2)
        ]);
        $stage = (string) ($data['stage'] ?? 'new');
        unset($data['stage']);
        $user = $this->user($request);
        $contact = isset($data['contact_id']) ? $this->visibleContact($request, (int) $data['contact_id']) : null;
        $contactId = $contact?->id;
        unset($data['contact_id']);
        if ($contactId !== null && ($open = $this->openDealFor($request, $contactId)) !== null) {
            return redirect("/{$this->area($request)}/pipeline/{$open->id}")->with('status', "{$open->name} is already in the pipeline.");
        }
        if ($contact !== null && $contact->kind !== 'vendor') {
            $contact->forceFill(['kind' => 'vendor'])->save(); // a seller prospect is a seller (Sprint 54.4)
        }
        $deal = PipelineDeal::query()->create([...$data, 'agency_id' => (int) $this->current->id(), 'source' => 'manual', 'stage' => $stage, 'agent_id' => $user->id,
            'email' => isset($data['email']) ? mb_strtolower((string) $data['email']) : null]);
        $next = app(NextSteps::class)->suggest($deal); // the agency's own next step for this stage (Sprint 50.6)
        $deal->forceFill(['stage_changed_at' => now(), 'first_contacted_at' => now(), 'contact_id' => $contactId,
            'next_action' => $next['text'] ?? null, 'next_action_at' => $next['at'] ?? null])->save();
        app(Pipeline::class)->activity($deal, $user, 'note', $contactId !== null ? 'Added to the pipeline from their contact' : 'Added to the pipeline');

        // "+ Add" in a column keeps you on the board; the full form opens the new prospect (Sprint 50.2).
        return $request->filled('stage') ? back()->with('status', "{$deal->name} added to ".PipelineDeal::STAGES[$stage].'.') : redirect("/{$this->area($request)}/pipeline/{$deal->id}")->with('status', 'Added.');
    }

    public function update(Request $request, int $deal): RedirectResponse
    {
        $model = $this->deal($request, $deal);
        $agencyId = (int) $this->current->id();
        $members = Agency::query()->findOrFail($agencyId)->members()->pluck('users.id')->map(fn ($v) => (int) $v)->all();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'email' => ['nullable', 'email', 'max:190'], 'phone' => ['nullable', 'string', 'max:32'],
            'expected_price' => ['nullable', 'integer', 'min:0'], 'commission_percent' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'next_action' => ['nullable', 'string', 'max:200'], 'next_action_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'agent_id' => ['nullable', 'integer', Rule::in($members)],
        ]);
        $tz = (string) config('sale.timezones.'.strtoupper((string) ($model->suburb->state ?? 'NSW')), 'Australia/Sydney');
        $model->fill([
            'name' => $data['name'], 'email' => $data['email'] ?? null, 'phone' => $data['phone'] ?? null, 'expected_price' => $data['expected_price'] ?? null,
            'commission_percent' => isset($data['commission_percent']) ? number_format((float) $data['commission_percent'], 2, '.', '') : null,
            'next_action' => $data['next_action'] ?? null,
            'next_action_at' => isset($data['next_action_at']) ? Carbon::parse((string) $data['next_action_at'], $tz)->utc() : null,
        ]);
        // Only principals and admins hand a prospect to someone else.
        if (isset($data['agent_id']) && $this->current->role()?->canManageTeam() === true && (int) $data['agent_id'] !== $model->agent_id) {
            app(Pipeline::class)->activity($model, $this->user($request), 'note', 'Handed to another agent');
            $model->agent_id = (int) $data['agent_id'];
        }
        $model->save();

        return back()->with('status', 'Saved.');
    }

    public function stage(Request $request, int $deal): RedirectResponse
    {
        $data = $request->validate(['stage' => ['required', Rule::in(array_keys(PipelineDeal::STAGES))], 'lost_reason' => ['nullable', 'string', 'max:200']]);
        app(Pipeline::class)->move($this->deal($request, $deal), (string) $data['stage'], $this->user($request), $data['lost_reason'] ?? null);

        return back();
    }

    public function activity(Request $request, int $deal): RedirectResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in(['note', 'call', 'email', 'sms', 'meeting'])], 'body' => ['required', 'string', 'max:5000']]);
        app(Pipeline::class)->activity($this->deal($request, $deal), $this->user($request), (string) $data['kind'], (string) $data['body']);

        return back();
    }

    public function bookAppraisal(Request $request, int $deal): RedirectResponse
    {
        $model = $this->deal($request, $deal);
        $data = $request->validate(['starts_at' => ['required', 'date_format:Y-m-d\TH:i'], 'location' => ['required', 'string', 'max:200'], 'minutes' => ['nullable', 'integer', 'min:15', 'max:240']]);
        $tz = (string) config('sale.timezones.'.strtoupper((string) ($model->suburb->state ?? 'NSW')), 'Australia/Sydney');
        app(Pipeline::class)->bookAppraisal($model, $this->user($request), Carbon::parse((string) $data['starts_at'], $tz), (string) $data['location'], (int) ($data['minutes'] ?? 45));

        return back()->with('status', $model->email !== null ? 'Booked. We emailed the owner, and remind them the day before.' : 'Booked.');
    }

    /**
     * Sprint 72.8: at the appraisal, with the owner's yes, the agent starts a Property Card for them and walks
     * through the home. The card opens straight away; the agent sends it to the owner when they are done.
     */
    public function startPropertyCard(Request $request, int $deal, AgentCards $cards): RedirectResponse
    {
        abort_unless(PropertyCards::on(), 404);
        $model = $this->deal($request, $deal);
        $category = $request->input('category') === 'commercial' ? 'commercial' : 'residential';
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'owner_said_yes' => ['accepted'],
            'category' => ['required', Rule::in(['residential', 'commercial'])],
            'property_type' => ['required', Rule::in(array_keys(CardChoices::types($category)))],
            'unit_number' => ['nullable', 'string', 'max:20'],
            'street_number' => ['nullable', 'string', 'max:20'],
            'street_name' => ['required', 'string', 'max:120'],
            'suburb' => ['required', 'string', 'max:80'],
            'state' => ['required', Rule::in(['NSW', 'VIC', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'])],
            'postcode' => ['required', 'regex:/^\d{4}$/'],
            'beds' => ['nullable', 'integer', 'min:0', 'max:20'],
            'baths' => ['nullable', 'integer', 'min:0', 'max:20'],
            'cars' => ['nullable', 'integer', 'min:0', 'max:20'],
        ], ['owner_said_yes.accepted' => 'Ask the owner first, then tick that they said yes.']);
        $details = array_intersect_key($data, array_flip(['category', 'property_type', 'unit_number', 'street_number', 'street_name', 'suburb', 'state', 'postcode', 'beds', 'baths', 'cars']));
        $card = $cards->start($this->user($request), $model, (string) $data['name'], (string) $data['email'], $details);

        return redirect()->route('seller.property-card.show', $card->id)->with('status', 'Walk through the home with the owner, then send the card to them.');
    }

    public function completeAppraisal(Request $request, int $deal, int $appraisal): RedirectResponse
    {
        $model = $this->deal($request, $deal);
        $visit = $model->appraisals()->whereNull('completed_at')->findOrFail($appraisal);
        $data = $request->validate(['outcome' => ['required', 'string', 'max:2000'], 'done' => ['array'], 'done.*' => ['integer', 'min:0', 'max:20'], 'price' => ['nullable', 'integer', 'min:0']]);
        app(Pipeline::class)->completeAppraisal($visit, $this->user($request), (string) $data['outcome'], array_values(array_map('intval', (array) ($data['done'] ?? []))), isset($data['price']) ? (int) $data['price'] : null);

        return back()->with('status', 'Appraisal recorded. Next: send a proposal.');
    }

    /**
     * Open tasks about a record (Sprint 14.4).
     *
     * @return list<array{id: int, title: string, due_at: string|null, who: string|null}>
     */
    public static function openTasks(string $type, int $id): array
    {
        return array_values(Task::query()->where('about_type', $type)->where('about_id', $id)->whereNull('done_at')->orderByRaw('due_at is null')->orderBy('due_at')->get()
            ->map(fn (Task $t) => ['id' => $t->id, 'title' => $t->title, 'due_at' => $t->due_at?->toIso8601String(), 'who' => User::query()->whereKey($t->user_id)->value('name')])->all());
    }

    public function show(Request $request, int $deal): Response
    {
        $model = $this->deal($request, $deal);
        $model->load(['agent', 'suburb', 'activities.user', 'appraisals.agent', 'listing']);
        $tz = (string) config('sale.timezones.'.strtoupper((string) ($model->suburb->state ?? 'NSW')), 'Australia/Sydney');

        return Inertia::render('pipeline/deal', [
            'area' => $this->area($request),
            'deal' => $this->present($model),
            'stages' => PipelineDeal::STAGES,
            'activities' => $model->activities->map(fn (PipelineActivity $a) => ['id' => $a->id, 'kind' => PipelineActivity::KINDS[$a->kind] ?? $a->kind, 'body' => $a->body,
                'by' => $a->user?->name, 'at' => $a->happened_at->setTimezone($tz)->format('j M g:ia')])->values(),
            'appraisals' => $model->appraisals->map(fn (Appraisal $a) => ['id' => $a->id, 'when' => $a->starts_at->setTimezone($tz)->format('l j F, g:ia'), 'location' => $a->location,
                'agent' => $a->agent->name, 'outcome' => $a->outcome, 'done' => $a->completed_at !== null])->values(),
            'checklist' => (array) config('leads.appraisal_checklist'),
            'propertyCard' => $this->propertyCard($model), // Sprint 72.8
            'tasks' => self::openTasks('deal', $model->id), 'repeats' => Task::REPEATS, // Sprint 14.4
            'authorities' => ListingAuthority::query()->where('pipeline_deal_id', $model->id)->latest('id')->get()->map(fn (ListingAuthority $a) => [
                'id' => $a->id, 'status' => ListingAuthority::STATUSES[$a->status] ?? $a->status, 'type' => ListingAuthority::TYPES[$a->authority_type] ?? $a->authority_type,
                'ends_on' => $a->ends_on->format('j M Y'),
            ])->values(),
            'proposals' => Proposal::query()->where('pipeline_deal_id', $model->id)->latest('id')->get()->map(fn (Proposal $p) => [
                'id' => $p->id, 'status' => $p->status, 'created' => $p->created_at->setTimezone($tz)->format('j M'),
                'opened' => $p->first_viewed_at?->setTimezone($tz)->format('j M g:ia'), 'views' => $p->view_count,
            ])->values(),
            'team' => $this->current->role()?->canManageTeam() === true ? Agency::query()->findOrFail((int) $this->current->id())->members()->orderBy('name')->get(['users.id', 'users.name']) : [],
            'assignments' => LeadAssignment::query()->with('user')->where('lead_type', 'deal')->where('lead_id', $model->id)->orderBy('id')->get()->map(fn (LeadAssignment $a) => [
                'agent' => $a->user->name, 'reason' => $a->reason, 'at' => $a->assigned_at->setTimezone('Australia/Sydney')->format('j M g:ia'),
                'moved' => $a->moved_at !== null ? ($a->move_reason ?? 'Moved on') : null,
            ])->values(),
        ]);
    }

    /** The agency's own next step and timing for each stage (Sprint 50.6). Principals and admins only. */
    public function nextStepDefaults(Request $request): RedirectResponse
    {
        abort_unless(in_array($this->current->role(), [AgencyRole::Principal, AgencyRole::Admin], true), 403);
        $stages = array_keys(NextSteps::DEFAULTS);
        $data = $request->validate([
            'steps' => ['required', 'array'],
            'steps.*.text' => ['required', 'string', 'max:190'],
            'steps.*.days' => ['required', 'integer', 'min:0', 'max:60'],
        ]);
        $steps = [];
        foreach ($stages as $stage) {
            if (isset($data['steps'][$stage])) {
                $steps[$stage] = ['text' => trim((string) $data['steps'][$stage]['text']), 'days' => (int) $data['steps'][$stage]['days']];
            }
        }
        $agency = Agency::query()->findOrFail((int) $this->current->id());
        $old = $agency->pipeline_next_steps;
        $agency->forceFill(['pipeline_next_steps' => $steps])->save();
        app(AuditLogger::class)->log('agency.next_steps_changed', $agency, ['steps' => $old], ['steps' => $steps], $this->user($request));

        return back()->with('status', 'Next steps saved. They apply when a prospect moves stage.');
    }

    /** The built-in views above the board (Sprint 50.9). */
    public const PRESETS = [
        'hot' => 'Hot sellers',
        'overdue' => 'Overdue',
        'appraisals_week' => 'This week’s appraisals',
        'new_week' => 'New this week',
        'proposals' => 'Proposals waiting',
    ];

    /** @param  Builder<PipelineDeal>  $query */
    private function preset(Builder $query, string $preset): void
    {
        $week = [now('Australia/Sydney')->startOfWeek()->utc(), now('Australia/Sydney')->endOfWeek()->utc()];
        match ($preset) {
            'hot' => $query->whereIn('stage', ['appraised', 'proposal_sent', 'authority_signed']),
            'overdue' => $query->whereNotIn('stage', ['lost', 'settled'])->whereNotNull('next_action_at')->where('next_action_at', '<', now()),
            'appraisals_week' => $query->whereHas('appraisals', fn (Builder $q) => $q->whereBetween('starts_at', $week)),
            'new_week' => $query->where('created_at', '>=', now()->subDays(7)),
            'proposals' => $query->where('stage', 'proposal_sent'),
            default => null,
        };
    }

    /** Save the board's current filters as a view, for yourself or (principals and admins) the whole agency. */
    public function saveView(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'filters' => ['required', 'array'],
            'filters.agent' => ['nullable', 'integer'], 'filters.office' => ['nullable', 'integer'], 'filters.source' => ['nullable', Rule::in(LeadContext::DEAL_SOURCES)],
            'filters.view' => ['nullable', Rule::in(['board', 'list'])], 'filters.preset' => ['nullable', Rule::in(array_keys(self::PRESETS))],
            'agency' => ['boolean'],
        ]);
        $shared = ($data['agency'] ?? false) && in_array($this->current->role(), [AgencyRole::Principal, AgencyRole::Admin], true);
        $filters = array_filter(array_intersect_key($data['filters'], array_flip(['agent', 'office', 'source', 'view', 'preset'])), fn ($v) => $v !== null && $v !== '');
        PipelineView::query()->create(['agency_id' => (int) $this->current->id(), 'user_id' => $shared ? null : $this->user($request)->id, 'name' => trim((string) $data['name']), 'filters' => $filters]);

        return back()->with('status', $shared ? 'View saved for the whole agency.' : 'View saved.');
    }

    public function deleteView(Request $request, int $view): RedirectResponse
    {
        $model = PipelineView::query()->where('agency_id', (int) $this->current->id())->findOrFail($view);
        $lead = in_array($this->current->role(), [AgencyRole::Principal, AgencyRole::Admin], true);
        abort_unless($model->user_id === $this->user($request)->id || ($model->user_id === null && $lead), 403);
        $model->delete();

        return back()->with('status', 'View removed.');
    }

    /** After a call, one tap logs how it went and sets what happens next (Sprint 50.8). */
    public const CALL_OUTCOMES = [
        'spoke' => 'Spoke to them',
        'no_answer' => 'No answer',
        'left_message' => 'Left a message',
        'booked' => 'Booked an appraisal',
    ];

    public function callOutcome(Request $request, int $deal): RedirectResponse
    {
        $model = $this->deal($request, $deal);
        $data = $request->validate(['outcome' => ['required', Rule::in(array_keys(self::CALL_OUTCOMES))], 'note' => ['nullable', 'string', 'max:500']]);
        $user = $this->user($request);
        $pipeline = app(Pipeline::class);
        $outcome = (string) $data['outcome'];
        $pipeline->activity($model, $user, 'call', self::CALL_OUTCOMES[$outcome].(($data['note'] ?? '') !== '' ? ': '.$data['note'] : '.'));
        $this->leads->contacted($model, $user);
        $sydney = fn (int $days) => now('Australia/Sydney')->addDays($days)->setTime(10, 0)->utc();
        match ($outcome) {
            'no_answer' => $model->forceFill(['next_action' => 'Try calling again', 'next_action_at' => $sydney(1)])->save(),
            'left_message' => $model->forceFill(['next_action' => 'Call back if they haven\'t replied', 'next_action_at' => $sydney(2)])->save(),
            'booked' => $model->stage === 'new' ? $pipeline->move($model, 'appraisal_booked', $user) : null,
            default => null,
        };

        return back()->with('status', $outcome === 'booked' ? 'Logged. Add the appraisal time so it goes in your calendar.' : 'Call logged.');
    }

    /** Change just the next step, from the side panel (Sprint 50.3). */
    public function nextStep(Request $request, int $deal): RedirectResponse
    {
        $model = $this->deal($request, $deal);
        $data = $request->validate(['next_action' => ['nullable', 'string', 'max:200'], 'next_action_at' => ['nullable', 'date_format:Y-m-d\TH:i']]);
        $tz = (string) config('sale.timezones.'.strtoupper((string) ($model->suburb->state ?? 'NSW')), 'Australia/Sydney');
        $model->forceFill([
            'next_action' => ($data['next_action'] ?? '') !== '' ? $data['next_action'] : null,
            'next_action_at' => isset($data['next_action_at']) ? Carbon::parse((string) $data['next_action_at'], $tz)->utc() : null,
        ])->save();

        return back()->with('status', 'Next step saved.');
    }

    /**
     * A prospect for the side panel: the details, what to do next and one timeline of everything that happened,
     * newest first: notes, calls, stage changes, appraisals, proposals, authorities and messages with them.
     *
     * @return array<string, mixed>|null
     */
    private function panel(Request $request): ?array
    {
        $id = $request->integer('deal');
        $model = $id > 0 ? $this->scope($request)->whereKey($id)->first() : null;
        if ($model === null) {
            return null;
        }
        $model->load(['agent', 'suburb', 'activities.user', 'appraisals.agent', 'listing']);
        $tz = (string) config('sale.timezones.'.strtoupper((string) ($model->suburb->state ?? 'NSW')), 'Australia/Sydney');
        $at = function (?CarbonInterface $c) use ($tz): array {
            $c = ($c ?? now())->copy();

            return ['at' => $c->setTimezone($tz)->format('j M, g:ia'), 'sort' => $c->getTimestamp()];
        };
        $items = [];
        if ($model->message !== null && $model->message !== '') {
            $items[] = ['kind' => 'Enquiry', 'body' => $model->message, 'by' => $model->name, ...$at($model->created_at)];
        }
        foreach ($model->activities as $a) {
            $items[] = ['kind' => PipelineActivity::KINDS[$a->kind] ?? $a->kind, 'body' => $a->body, 'by' => $a->user?->name, ...$at($a->happened_at)];
        }
        foreach ($model->appraisals as $a) {
            $items[] = ['kind' => 'Appraisal', 'body' => ($a->completed_at !== null ? 'Appraised' : 'Booked for '.$a->starts_at->copy()->setTimezone($tz)->format('l j F, g:ia')).' at '.$a->location, 'by' => $a->agent->name, ...$at(($a->completed_at ?? $a->created_at))];
        }
        foreach (Proposal::query()->where('pipeline_deal_id', $model->id)->get() as $p) {
            $items[] = ['kind' => 'Proposal', 'body' => 'Proposal '.$p->status.($p->first_viewed_at !== null ? ', opened '.$p->view_count.' times' : ''), 'by' => null, ...$at($p->created_at)];
        }
        foreach (ListingAuthority::query()->where('pipeline_deal_id', $model->id)->get() as $a) {
            $items[] = ['kind' => 'Authority', 'body' => (ListingAuthority::TYPES[$a->authority_type] ?? $a->authority_type).': '.(ListingAuthority::STATUSES[$a->status] ?? $a->status), 'by' => null, ...$at($a->created_at)];
        }
        if ($model->contact_id !== null) {
            $conversations = Conversation::query()->withoutGlobalScopes()->where('agency_id', $model->agency_id)->where('contact_id', $model->contact_id)->pluck('id');
            foreach (Message::query()->whereIn('conversation_id', $conversations)->where('direction', '!=', 'note')->latest('id')->limit(20)->get() as $m) {
                $items[] = ['kind' => ($m->direction === 'in' ? 'From them' : 'To them').' ('.$m->channel.')', 'body' => Str::limit($m->body, 400), 'by' => null, ...$at($m->created_at)];
            }
        }
        usort($items, fn (array $x, array $y) => $y['sort'] <=> $x['sort']);

        $suggest = app(NextSteps::class)->suggest($model);

        return [
            'deal' => $this->present($model),
            // Sprint 50.6: offered when it differs from what's set, to accept in one press.
            'suggested' => $suggest !== null && $suggest['text'] !== $model->next_action
                ? ['text' => $suggest['text'], 'at' => $suggest['at']->copy()->setTimezone($tz)->format('Y-m-d\TH:i'), 'when' => $suggest['at']->copy()->setTimezone($tz)->format('D j M, g:ia')] : null,
            'timeline' => array_map(fn (array $i) => array_diff_key($i, ['sort' => true]), array_slice($items, 0, 60)),
            'conversation' => $model->contact_id !== null ? Conversation::query()->withoutGlobalScopes()->where('agency_id', $model->agency_id)->where('contact_id', $model->contact_id)->latest('last_message_at')->value('id') : null,
        ];
    }

    public function contacted(Request $request, int $deal): RedirectResponse
    {
        $this->leads->contacted($this->deal($request, $deal), $this->user($request));

        return back()->with('status', 'Noted. The lead is yours.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function present(PipelineDeal $d): array
    {
        return [
            'id' => $d->id, 'name' => $d->name, 'email' => $d->email, 'phone' => $d->phone, 'address' => $d->address, 'suburb' => $d->suburb?->label(),
            'property_type' => $d->property_type, 'source' => $d->sourceLabel(), 'stage' => $d->stage, 'stage_label' => $d->stageLabel(),
            'expected_price' => $d->expected_price, 'commission_percent' => $d->commission_percent, 'next_action' => $d->next_action,
            'next_action_at' => $d->next_action_at?->setTimezone('Australia/Sydney')->format('Y-m-d\TH:i'), 'lost_reason' => $d->lost_reason, 'message' => $d->message,
            'agent' => $d->agent?->name, 'agent_id' => $d->agent_id, 'contacted' => $d->first_contacted_at !== null, 'listing_id' => $d->listing?->public_id,
            'created' => $d->created_at->setTimezone('Australia/Sydney')->format('j M Y'),
        ];
    }

    /**
     * A new prospect filled in from a contact (and the conversation it came from), so nothing is retyped.
     *
     * @return array{contact_id: int, name: string, email: string, phone: string, address: string, message: string}|null
     */
    private function prefill(Request $request): ?array
    {
        $contact = $this->visibleContact($request, $request->integer('contact'));
        if ($contact === null) {
            return null;
        }
        $message = '';
        if ($request->filled('conversation')) {
            $conversation = Conversation::query()->withoutGlobalScopes()->where('agency_id', (int) $this->current->id())
                ->where('contact_id', $contact->id)->whereKey($request->integer('conversation'))->first();
            $message = (string) $conversation?->messages()->where('direction', 'in')->latest('id')->value('body');
        }

        return ['contact_id' => $contact->id, 'name' => (string) ($contact->name ?? ''), 'email' => (string) ($contact->email ?? ''),
            'phone' => (string) ($contact->mobile ?? $contact->phone ?? ''), 'address' => (string) ($contact->address ?? ''), 'message' => Str::limit($message, 2000, '')];
    }

    /** The contact's seller prospect that is still open (not lost or settled), if any (Sprint 54.4). */
    private function openDealFor(Request $request, int $contactId): ?PipelineDeal
    {
        $contact = $this->visibleContact($request, $contactId);

        return $contact === null ? null : PipelineDeal::query()->where('agency_id', (int) $this->current->id())->where('contact_id', $contact->id)
            ->whereNotIn('stage', ['lost', 'settled'])->latest('id')->first();
    }

    /** A contact of this agency the person may see: shared, theirs, or any for principals and admins. */
    private function visibleContact(Request $request, int $id): ?Contact
    {
        if ($id <= 0) {
            return null;
        }
        $contact = Contact::query()->withoutGlobalScopes()->where('agency_id', (int) $this->current->id())->whereNull('merged_into_id')->whereKey($id)->first();
        if ($contact === null) {
            return null;
        }
        $userId = $this->user($request)->id;
        $lead = in_array($this->current->role(), [AgencyRole::Principal, AgencyRole::Admin], true);

        return ! $contact->private || $lead || $contact->owner_user_id === $userId || $contact->agent_id === $userId ? $contact : null;
    }

    /**
     * Deals this person can see: their own, or the agency's for principals and admins.
     *
     * @return Builder<PipelineDeal>
     */
    protected function scope(Request $request): Builder
    {
        $query = PipelineDeal::query()->where('agency_id', (int) $this->current->id());
        if ($this->area($request) === 'agent' || $this->current->role() === AgencyRole::Agent) {
            $query->where('agent_id', $this->user($request)->id);
        }

        return $query;
    }

    /**
     * Sprint 72.8: the card started for this prospect, while the agent holds it; after the owner takes it, only that they did.
     *
     * @return array<string, mixed>|null
     */
    private function propertyCard(PipelineDeal $deal): ?array
    {
        if (! PropertyCards::on()) {
            return null;
        }
        $card = PropertyCard::query()->where('pipeline_deal_id', $deal->id)->latest()->first();
        $suburb = $deal->suburb ?? $this->suburbFromAddress($deal->address);
        $start = ['name' => $deal->name, 'email' => $deal->email, 'address' => $deal->address, 'suburb' => $suburb?->name, 'state' => $suburb?->state, 'postcode' => $suburb?->postcode,
            'commercial' => in_array($deal->property_type, ['commercial', 'office', 'retail', 'industrial'], true)];
        if ($card === null) {
            return ['card' => null, 'start' => $start, 'types' => ['residential' => CardChoices::HOME_TYPES, 'commercial' => CardChoices::COMMERCIAL_TYPES]];
        }

        return ['card' => $card->heldByAgent()
            ? ['id' => $card->id, 'state' => $card->sent_at !== null ? 'sent' : 'started', 'sent' => $card->sent_at?->timezone('Australia/Sydney')->format('j M')]
            : ['id' => null, 'state' => 'taken', 'sent' => null], 'start' => $start, 'types' => ['residential' => CardChoices::HOME_TYPES, 'commercial' => CardChoices::COMMERCIAL_TYPES]];
    }

    /** "12 Wren Street, Hillcrest" with no suburb picked: the suburb after the comma, when its name matches just one. */
    private function suburbFromAddress(string $address): ?Suburb
    {
        $part = trim((string) preg_replace('/\s+(NSW|VIC|QLD|WA|SA|TAS|ACT|NT)\b.*$/i', '', trim((string) (explode(',', $address, 2)[1] ?? ''))));
        if ($part === '') {
            return null;
        }
        $found = Suburb::query()->whereRaw('lower(name) = ?', [mb_strtolower($part)])->limit(2)->get();

        return $found->count() === 1 ? $found->first() : null;
    }

    protected function deal(Request $request, int $id): PipelineDeal
    {
        return $this->scope($request)->findOrFail($id);
    }

    protected function area(Request $request): string
    {
        return $request->route('area') === 'agent' ? 'agent' : 'agency';
    }

    protected function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
