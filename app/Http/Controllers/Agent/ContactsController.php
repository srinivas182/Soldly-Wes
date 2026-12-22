<?php

namespace App\Http\Controllers\Agent;

use App\Domain\Agency\Models\Agency;
use App\Domain\Contact\Import\ContactImport;
use App\Domain\Contact\Import\ContactImports;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Models\ContactActivity;
use App\Domain\Contact\Phone;
use App\Domain\Contact\Workspace\CallList;
use App\Domain\Contact\Workspace\CardReader;
use App\Domain\Contact\Workspace\ContactAccess;
use App\Domain\Contact\Workspace\ContactTimeline;
use App\Domain\Contact\Workspace\ContactWorkspace;
use App\Domain\Contact\Workspace\VcardReader;
use App\Domain\Mailbox\Mailboxes;
use App\Domain\Newsletter\Engagement;
use App\Domain\Performance\LeadBriefs;
use App\Domain\Plans\FollowUpPlans;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The agent's contacts, a timeline for each, and who to call today (Sprint 33.1). */
class ContactsController extends Controller
{
    public function __construct(
        private readonly CurrentAgency $current,
        private readonly ContactAccess $access,
        private readonly ContactWorkspace $workspace,
    ) {}

    public static function routes(): void
    {
        Route::get('contacts', [self::class, 'index'])->name('contacts.index');
        Route::post('contacts', [self::class, 'store'])->middleware('throttle:60,1')->name('contacts.store');
        Route::post('contacts/card', [self::class, 'card'])->middleware('throttle:20,1')->name('contacts.card');
        Route::post('contacts/import', [self::class, 'importStore'])->middleware('throttle:10,1')->name('contacts.import');
        Route::post('contacts/import/{import}/run', [self::class, 'importRun'])->whereNumber('import')->middleware('throttle:5,1')->name('contacts.import.run');
        Route::delete('contacts/import/{import}', [self::class, 'importCancel'])->whereNumber('import')->name('contacts.import.cancel');
        Route::get('contacts/{contact}', [self::class, 'show'])->whereNumber('contact')->name('contacts.show');
        Route::patch('contacts/{contact}', [self::class, 'update'])->whereNumber('contact')->name('contacts.update');
        Route::post('contacts/{contact}/activities', [self::class, 'log'])->whereNumber('contact')->middleware('throttle:120,1')->name('contacts.log');
        Route::get('call-list', [self::class, 'callList'])->name('call-list');
    }

    public function index(Request $request): Response
    {
        $agency = $this->agency();
        $user = $this->authUser($request);
        $search = trim((string) $request->query('q', ''));
        $tag = trim((string) $request->query('tag', ''));
        $scope = $request->query('scope') === 'team' && $agency->contact_sharing === 'team' ? 'team' : 'mine';
        $contacts = $this->access->visible($user, $agency)
            ->when($scope === 'mine', fn (Builder $q) => $q->where('agent_id', $user->id))
            ->when($tag !== '', fn (Builder $q) => $q->whereJsonContains('tags', $tag))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q->where('name', 'ilike', "%{$search}%")->orWhere('email', 'like', '%'.mb_strtolower($search).'%')
                ->orWhere('mobile', 'like', '%'.(Phone::normalise($search) ?? $search).'%')->orWhere('address', 'ilike', "%{$search}%")))
            ->orderByRaw('name is null')->orderBy('name')->paginate(50)->withQueryString();
        $import = ContactImport::query()->where('agency_id', $agency->id)->where('agent_id', $user->id)->where('status', 'preview')->latest('id')->first();

        return Inertia::render('areas/agent/contacts', [
            'filters' => ['q' => $search, 'tag' => $tag, 'scope' => $scope],
            'sharing' => $agency->contact_sharing,
            'export' => DB::table('contact_export_requests')->where('agency_id', $agency->id)->where('user_id', $user->id)->whereIn('status', ['waiting', 'approved'])->value('status'), // Sprint 33.9
            'kinds' => Contact::KINDS,
            'tags' => $this->tagCloud($user, $agency),
            'contacts' => [
                'data' => collect($contacts->items())->map(fn (Contact $c) => $this->row($c))->values(),
                'total' => $contacts->total(), 'next' => $contacts->nextPageUrl(), 'prev' => $contacts->previousPageUrl(),
            ],
            'card_reader' => app(CardReader::class)->available(),
            'import' => $import === null ? null : ['id' => $import->id, 'source' => $import->source_name, ...$import->preview],
            'call_list' => array_slice(app(CallList::class)->for($user, $agency, 5), 0, 5),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:190'],
            'mobile' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'kind' => ['nullable', Rule::in(array_keys(Contact::KINDS))],
            'tags' => ['nullable', 'array', 'max:30'], 'tags.*' => ['string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'private' => ['boolean'],
            'marketing' => ['boolean'],
            'confirm_marketing' => ['exclude_unless:marketing,true', 'accepted'],
        ], ['confirm_marketing.accepted' => 'Confirm they agreed to receive marketing.']);
        $agency = $this->agency();
        $user = $this->authUser($request);
        [$contact, $existed] = $this->workspace->add($agency, $user, $data);
        if (! $this->access->visible($user, $agency)->whereKey($contact->id)->exists()) {
            $agent = $contact->agent_id !== null ? DB::table('users')->where('id', $contact->agent_id)->value('name') : null;

            return back()->with('status', 'This person is already looked after by '.($agent ?? 'another agent').'. Ask them, or your principal, to share the contact.');
        }

        return redirect("/agent/contacts/{$contact->id}")->with('status', $existed ? 'They were already in your contacts; we added the new details.' : 'Contact added.');
    }

    public function card(Request $request, CardReader $reader): JsonResponse
    {
        $request->validate(['card' => ['required', 'file', 'max:8192']]);
        $file = $request->file('card');
        abort_if(! $file instanceof UploadedFile, 422);

        return response()->json($reader->read($file));
    }

    public function show(Request $request, int $contact, ContactTimeline $timeline): Response
    {
        $agency = $this->agency();
        $user = $this->authUser($request);
        $model = $this->access->find($user, $agency, $contact);

        return Inertia::render('areas/agent/contact', [
            'contact' => [
                ...$this->row($model), 'phone' => Phone::display($model->phone), 'address' => $model->address, 'notes' => $model->notes, 'private' => $model->private,
                'mine' => $model->agent_id === $user->id, 'agent' => $model->agent_id !== null ? DB::table('users')->where('id', $model->agent_id)->value('name') : null,
                'opted_out' => $model->opted_out_at !== null, 'sms_opted_out' => $model->sms_opted_out_at !== null,
            ],
            'kinds' => Contact::KINDS,
            'activity_kinds' => ContactActivity::KINDS,
            'outcomes' => ContactActivity::OUTCOMES,
            'consents' => $model->consents()->orderByDesc('given_at')->get()->map(fn ($c) => [
                'purpose' => $c->purpose, 'channel' => $c->channel, 'source' => $c->source, 'given_at' => $c->given_at->toIso8601String(), 'withdrawn_at' => $c->withdrawn_at?->toIso8601String(),
            ])->values(),
            'timeline' => $timeline->for($model, 'agent', $user->id),
            'emails' => app(Mailboxes::class)->threads($model->id, $user->id), // Sprint 33.6: own threads, to mark private
            'brief' => app(LeadBriefs::class)->latestFor($model->id), // Sprint 33.7
            'engagement' => ['score' => (int) $model->engagement_score, 'reasons' => app(Engagement::class)->reasons($model)], // Sprint 33.5
            'plans' => app(FollowUpPlans::class)->forContact($model, $agency, $user), // Sprint 33.4
        ]);
    }

    public function update(Request $request, int $contact): RedirectResponse
    {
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
        ]);
        $user = $this->authUser($request);
        $model = $this->access->find($user, $this->agency(), $contact);
        if (array_key_exists('private', $data) && $model->agent_id !== $user->id) {
            unset($data['private']); // only the agent who looks after someone makes them private
        }
        $this->workspace->update($model, $user, $data, canAssign: false);

        return back()->with('status', 'Contact saved.');
    }

    public function log(Request $request, int $contact): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(ContactActivity::KINDS))],
            'outcome' => ['nullable', Rule::in(array_keys(ContactActivity::OUTCOMES))],
            'body' => ['nullable', 'string', 'max:5000'],
        ]);
        $user = $this->authUser($request);
        $model = $this->access->find($user, $this->agency(), $contact);
        $this->workspace->log($model, $user, (string) $data['kind'], $data['outcome'] ?? null, $data['body'] ?? null);

        return back()->with('status', 'Saved to their timeline.');
    }

    public function callList(Request $request, CallList $list): Response
    {
        return Inertia::render('areas/agent/call-list', [
            'people' => $list->for($this->authUser($request), $this->agency()),
            'upcoming' => $list->upcoming($this->authUser($request), $this->agency()), // Sprint 54.1
            'outcomes' => ContactActivity::OUTCOMES,
        ]);
    }

    /** An agent's own CSV or phone contacts (vCard): a dry run first, then the contacts are theirs. */
    public function importStore(Request $request, ContactImports $imports, VcardReader $vcards): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:10240']]);
        $file = $request->file('file');
        abort_if(! $file instanceof UploadedFile, 422);
        $agency = $this->agency();
        $user = $this->authUser($request);
        ContactImport::query()->where('agency_id', $agency->id)->where('agent_id', $user->id)->where('status', 'preview')->delete();
        $text = (string) $file->get();
        $isVcard = str_ends_with(mb_strtolower($file->getClientOriginalName()), '.vcf') || stripos(substr($text, 0, 200), 'BEGIN:VCARD') !== false;
        $imports->preview($agency, $isVcard ? $vcards->toCsv($text) : $text, $file->getClientOriginalName(), $user, $user->id);

        return back();
    }

    public function importRun(Request $request, int $import, ContactImports $imports): RedirectResponse
    {
        $model = $this->ownImport($request, $import);
        $imports->run($model, $this->authUser($request));

        return back()->with('status', 'Contacts imported: '.((int) ($model->fresh()?->summary['created'] ?? 0)).' new, '.((int) ($model->fresh()?->summary['updated'] ?? 0)).' merged with ones you have.');
    }

    public function importCancel(Request $request, int $import): RedirectResponse
    {
        $model = $this->ownImport($request, $import);
        abort_unless($model->status === 'preview', 422);
        $model->delete();

        return back();
    }

    private function ownImport(Request $request, int $id): ContactImport
    {
        return ContactImport::query()->where('agency_id', $this->agency()->id)->where('agent_id', $this->authUser($request)->id)->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function row(Contact $c): array
    {
        return [
            'id' => $c->id, 'name' => $c->displayName(), 'email' => $c->email, 'mobile' => Phone::display($c->mobile), 'mobile_e164' => $c->mobile, 'kind' => $c->kind,
            'tags' => $c->tags ?? [], 'private' => $c->private,
        ];
    }

    /** @return list<string> */
    private function tagCloud(User $user, Agency $agency): array
    {
        $tags = [];
        foreach ($this->access->visible($user, $agency)->whereNotNull('tags')->limit(3000)->pluck('tags') as $list) {
            foreach ((array) $list as $tag) {
                $tags[(string) $tag] = ($tags[(string) $tag] ?? 0) + 1;
            }
        }
        arsort($tags);

        return array_slice(array_map('strval', array_keys($tags)), 0, 30);
    }

    private function agency(): Agency
    {
        return $this->current->get() ?? abort(404);
    }
}
