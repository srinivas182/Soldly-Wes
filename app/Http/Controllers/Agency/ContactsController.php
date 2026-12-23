<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agent\Models\Task;
use App\Domain\Contact\Contacts;
use App\Domain\Contact\Import\ContactImport;
use App\Domain\Contact\Import\ContactImports;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Models\ContactActivity;
use App\Domain\Contact\Phone;
use App\Domain\Contact\Workspace\ContactAccess;
use App\Domain\Contact\Workspace\ContactTimeline;
use App\Domain\Contact\Workspace\ContactWorkspace;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Newsletter\Engagement;
use App\Domain\Performance\LeadBriefs;
use App\Domain\Plans\FollowUpPlans;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Leads\DealsController;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The agency's contacts: search, details with consent and history, merging, import and export. */
class ContactsController extends Controller
{
    public function __construct(
        private readonly CurrentAgency $current,
        private readonly Contacts $contacts,
        private readonly ContactImports $imports,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $kind = (string) $request->query('kind', '');
        $agent = (string) $request->query('agent', '');
        $contacts = $this->owned()
            ->when($kind !== '' && isset(Contact::KINDS[$kind]), fn (Builder $q) => $q->where('kind', $kind))
            ->when($agent === 'none', fn (Builder $q) => $q->whereNull('agent_id'))
            ->when(ctype_digit($agent), fn (Builder $q) => $q->where('agent_id', (int) $agent))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q->where('name', 'like', "%{$search}%")->orWhere('email', 'like', '%'.mb_strtolower($search).'%')->orWhere('mobile', 'like', '%'.(Phone::normalise($search) ?? $search).'%')))
            ->withCount(['consents as marketing_count' => fn ($q) => $q->where('purpose', 'marketing')->whereNull('withdrawn_at')])
            ->withMax('conversations as last_message_at', 'last_message_at')
            ->orderBy('name')->paginate(50)->withQueryString();
        $teamNames = collect($this->team())->pluck('name', 'id');
        $imports = ContactImport::query()->where('agency_id', $this->agencyId())->latest('id')->limit(5)->get();
        $preview = $imports->firstWhere('status', 'preview');

        return Inertia::render('areas/agency/contacts', [
            'filters' => ['q' => $search, 'kind' => $kind, 'agent' => $agent],
            'kinds' => Contact::KINDS,
            'kind_counts' => $this->owned()->selectRaw('kind, count(*) as n')->groupBy('kind')->pluck('n', 'kind'), // Sprint 55.4
            'team' => $this->team(), // Sprint 33.1
            'sharing' => ['value' => $this->agency()->contact_sharing, 'options' => ContactAccess::SHARING, 'can_change' => $this->authUser($request)->roleIn($this->agencyId()) === AgencyRole::Principal],
            'contacts' => [
                'data' => collect($contacts->items())->map(fn (Contact $c) => [
                    'id' => $c->id, 'name' => $c->displayName(), 'email' => $c->email, 'mobile' => Phone::display($c->mobile), 'kind' => $c->kind, 'agent_id' => $c->agent_id, 'private' => $c->private,
                    'marketing' => (int) $c->getAttribute('marketing_count') > 0 && $c->opted_out_at === null, 'opted_out' => $c->opted_out_at !== null,
                    // Sprint 55.4: who looks after them and when they were last in touch.
                    'agent' => $c->agent_id !== null ? ($teamNames[$c->agent_id] ?? null) : null,
                    'last_at' => ($last = $c->getAttribute('last_message_at')) !== null ? Carbon::parse((string) $last)->diffForHumans() : null,
                    'added' => $c->created_at?->diffForHumans(),
                ])->values(),
                'total' => $contacts->total(),
                'next' => $contacts->nextPageUrl(),
                'prev' => $contacts->previousPageUrl(),
            ],
            'preview' => $preview === null ? null : ['id' => $preview->id, 'source' => $preview->source_name, 'columns' => $preview->columns, 'fields' => array_keys(ContactImports::FIELDS), ...$preview->preview],
            'history' => $imports->where('status', '!=', 'preview')->map(fn (ContactImport $i) => [
                'id' => $i->id, 'source' => $i->source_name, 'status' => $i->status, 'summary' => $i->summary, 'at' => $i->created_at->toIso8601String(), 'can_undo' => $i->canUndo(),
            ])->values(),
        ]);
    }

    public function show(int $contact, ContactTimeline $timeline): Response
    {
        $model = $this->find($contact);
        $conversations = Conversation::query()->where('contact_id', $model->id)->with('listing')->latest('last_message_at')->get();

        return Inertia::render('areas/agency/contact', [
            'contact' => [
                'id' => $model->id, 'name' => $model->name, 'email' => $model->email, 'mobile' => Phone::display($model->mobile), 'kind' => $model->kind,
                'notes' => $model->notes, 'source' => $model->source, 'created_at' => $model->created_at?->toIso8601String(), 'opted_out_at' => $model->opted_out_at?->toIso8601String(),
                'phone' => Phone::display($model->phone), 'address' => $model->address, 'tags' => $model->tags ?? [], 'agent_id' => $model->agent_id, 'private' => $model->private, // Sprint 33.1
            ],
            'kinds' => Contact::KINDS,
            'team' => $this->team(),
            'timeline' => $timeline->for($model, 'agency', $this->authUser(request())->id),
            'brief' => app(LeadBriefs::class)->latestFor($model->id), // Sprint 33.7
            'engagement' => ['score' => (int) $model->engagement_score, 'reasons' => app(Engagement::class)->reasons($model)], // Sprint 33.5
            'plans' => app(FollowUpPlans::class)->forContact($model, $this->agency(), $this->authUser(request())), // Sprint 33.4
            'activity_kinds' => ContactActivity::KINDS,
            'outcomes' => ContactActivity::OUTCOMES,
            'tasks' => DealsController::openTasks('contact', $model->id), 'repeats' => Task::REPEATS, // Sprint 14.4
            'consents' => $model->consents()->orderByDesc('given_at')->get()->map(fn ($c) => [
                'purpose' => $c->purpose, 'channel' => $c->channel, 'source' => $c->source, 'given_at' => $c->given_at->toIso8601String(), 'withdrawn_at' => $c->withdrawn_at?->toIso8601String(),
            ])->values(),
            'conversations' => $conversations->map(fn (Conversation $c) => [
                'id' => $c->id, 'subject' => $c->subject, 'status' => $c->status, 'last_at' => $c->last_message_at?->toIso8601String(), 'messages' => $c->messages()->where('direction', '!=', 'note')->count(),
            ])->values(),
        ]);
    }

    public function update(Request $request, int $contact, ContactWorkspace $workspace): RedirectResponse
    {
        $model = $this->find($contact);
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:190'],
            'mobile' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'kind' => ['required', Rule::in(array_keys(Contact::KINDS))],
            'tags' => ['nullable', 'array', 'max:30'], 'tags.*' => ['string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'private' => ['boolean'],
            'agent_id' => ['nullable', 'integer', Rule::in(array_column($this->team(), 'id'))],
        ]);
        $workspace->update($model, $this->authUser($request), $data, canAssign: true);

        return back()->with('status', 'Contact saved.');
    }

    /** Log a call, text, email, meeting or note (Sprint 33.1). */
    public function log(Request $request, int $contact, ContactWorkspace $workspace): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(ContactActivity::KINDS))],
            'outcome' => ['nullable', Rule::in(array_keys(ContactActivity::OUTCOMES))],
            'body' => ['nullable', 'string', 'max:5000'],
        ]);
        $workspace->log($this->find($contact), $this->authUser($request), (string) $data['kind'], $data['outcome'] ?? null, $data['body'] ?? null);

        return back()->with('status', 'Saved to their timeline.');
    }

    /** Who on the team sees which contacts (principals, Sprint 33.1). */
    public function sharing(Request $request): RedirectResponse
    {
        $data = $request->validate(['sharing' => ['required', Rule::in(array_keys(ContactAccess::SHARING))]]);
        $agency = $this->agency();
        $old = $agency->contact_sharing;
        $agency->forceFill(['contact_sharing' => $data['sharing']])->save();
        $this->audit->log('contacts.sharing', $agency, ['sharing' => $old], ['sharing' => $data['sharing']], $this->authUser($request));

        return back()->with('status', 'Saved: '.ContactAccess::SHARING[$data['sharing']].'.');
    }

    /** @return list<array{id: int, name: string}> */
    private function team(): array
    {
        return array_values($this->agency()->members()->wherePivot('status', 'active')->orderBy('name')->get(['users.id', 'users.name'])
            ->map(fn ($u) => ['id' => (int) $u->id, 'name' => (string) $u->name])->all());
    }

    private function agency(): Agency
    {
        return $this->current->get() ?? abort(404);
    }

    public function consent(Request $request, int $contact): RedirectResponse
    {
        $model = $this->find($contact);
        $give = $request->boolean('marketing');
        if ($give) {
            $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Confirm the person agreed to receive marketing.']);
            $model->forceFill(['opted_out_at' => null])->save();
            $this->contacts->giveConsent($model, 'recorded by '.$this->authUser($request)->name);
        } else {
            $this->contacts->optOut($model);
        }
        $this->audit->log($give ? 'contact.consent_given' : 'contact.opted_out', $model, [], [], $this->authUser($request));

        return back()->with('status', $give ? 'Marketing consent recorded.' : 'Opted out of marketing.');
    }

    public function merge(Request $request, int $contact): RedirectResponse
    {
        $keep = $this->find($contact);
        $duplicate = $this->find((int) $request->validate(['duplicate_id' => ['required', 'integer']])['duplicate_id']);
        $this->contacts->merge($keep, $duplicate);
        $this->audit->log('contact.merged', $keep, ['duplicate' => $duplicate->id], [], $this->authUser($request));

        return back()->with('status', 'Contacts merged.');
    }

    public function export(): StreamedResponse
    {
        $agencyId = $this->agencyId();

        return response()->streamDownload(function () use ($agencyId): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, ['Name', 'Email', 'Mobile', 'Type', 'Marketing consent', 'Opted out', 'Notes', 'Other phone', 'Address', 'Tags', 'Agent', 'Date added'], ',', '"', '');
            $agents = DB::table('users')->whereIn('id', DB::table('agency_user')->where('agency_id', $agencyId)->select('user_id'))->pluck('name', 'id');
            Contacts::owned(['agency_id' => $agencyId, 'owner_user_id' => null])->with('consents')->orderBy('id')->chunk(500, function ($chunk) use ($out, $agents): void {
                foreach ($chunk as $c) {
                    /** @var Contact $c */
                    fputcsv($out, [$c->name, $c->email, Phone::display($c->mobile), Contact::KINDS[$c->kind] ?? $c->kind,
                        $c->consents->where('purpose', 'marketing')->whereNull('withdrawn_at')->isNotEmpty() ? 'Yes' : 'No', $c->opted_out_at?->toDateString(), $c->notes,
                        Phone::display($c->phone), $c->address, implode('; ', $c->tags ?? []), $c->agent_id !== null ? ($agents[$c->agent_id] ?? null) : null, ($c->first_contact_at ?? $c->created_at)?->toDateString()], ',', '"', '');
                }
            });
            fclose($out);
        }, 'contacts-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function importStore(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:10240']]);
        ContactImport::query()->where('agency_id', $this->agencyId())->where('status', 'preview')->delete();
        $file = $request->file('file');
        abort_if(is_array($file) || $file === null, 422);
        $agency = $this->current->get();
        abort_if($agency === null, 404);
        $this->imports->preview($agency, (string) $file->get(), $file->getClientOriginalName(), $this->authUser($request));

        return back();
    }

    public function importColumns(Request $request, int $import): RedirectResponse
    {
        /** @var array<string, string|null> $columns */
        $columns = (array) $request->validate(['columns' => ['required', 'array']])['columns'];
        $this->imports->remap($this->import($import), $columns);

        return back();
    }

    public function importRun(Request $request, int $import): RedirectResponse
    {
        $this->imports->run($this->import($import), $this->authUser($request));

        return back()->with('status', 'Contacts imported.');
    }

    public function importCancel(int $import): RedirectResponse
    {
        $model = $this->import($import);
        abort_unless($model->status === 'preview', 422);
        $model->delete();

        return back();
    }

    public function importUndo(Request $request, int $import): RedirectResponse
    {
        $count = $this->imports->undo($this->import($import), $this->authUser($request));

        return back()->with('status', "Import undone for {$count} contacts.");
    }

    /**
     * @return Builder<Contact>
     */
    private function owned(): Builder
    {
        return Contacts::owned(['agency_id' => $this->agencyId(), 'owner_user_id' => null]);
    }

    private function find(int $id): Contact
    {
        return $this->owned()->findOrFail($id);
    }

    private function import(int $id): ContactImport
    {
        return ContactImport::query()->where('agency_id', $this->agencyId())->findOrFail($id);
    }

    private function agencyId(): int
    {
        $id = $this->current->id();
        abort_if($id === null, 404);

        return $id;
    }
}
