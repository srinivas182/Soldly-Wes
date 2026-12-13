<?php

namespace App\Http\Controllers\Crm;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\Office;
use App\Domain\Crm\Connectors\CrmConnector;
use App\Domain\Crm\Connectors\CrmConnectors;
use App\Domain\Crm\CrmConnections;
use App\Domain\Crm\Models\CrmChange;
use App\Domain\Crm\Models\CrmConflict;
use App\Domain\Crm\Models\CrmConnection;
use App\Domain\Crm\Models\CrmReview;
use App\Domain\Crm\Models\CrmUserLink;
use App\Domain\Shared\Outbox\OutboxDelivery;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\Portal;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** "Your CRM" (Sprint 14.1): connect the agency's CRM, choose what syncs, and look after it. */
class CrmController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly CrmConnections $connections, private readonly CrmConnectors $connectors) {}

    public function index(): Response
    {
        $agency = $this->agency();
        $members = User::query()->whereHas('agencies', fn ($q) => $q->where('agencies.id', $agency->id))->orderBy('name')->get(['users.id', 'users.name', 'users.email']);

        return Inertia::render('areas/agency/crm', [
            'crms' => collect($this->connectors->all())->map(fn (CrmConnector $c) => [
                'key' => $c->key(), 'label' => $c->label(), 'available' => $c->available(), 'fields' => $c->fields(), 'types' => $c->types(),
                'per_office' => $c->key() === 'agentbox', 'paid_api' => $c->key() === 'rex', 'guide' => $c->guide(),
            ])->values(),
            'connections' => CrmConnection::query()->where('agency_id', $agency->id)->where('status', '!=', 'disconnected')->orderBy('id')->get()->map(fn (CrmConnection $c) => $this->present($c, $agency))->values(),
            'members' => $members->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email])->values(),
            'offices' => Office::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function connect(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'crm' => ['required', Rule::in(CrmConnectors::KEYS)],
            'office_id' => ['nullable', 'integer'],
            'credentials' => ['required', 'array'],
            'credentials.*' => ['nullable', 'string', 'max:2000'],
        ]);
        $connector = $this->connectors->for($data['crm']);
        $credentials = [];
        foreach ($connector->fields() as $field) {
            $value = trim((string) ($data['credentials'][$field['key']] ?? ''));
            if ($value === '') {
                return back()->withErrors(['credentials' => "Enter the {$field['label']}."]);
            }
            $credentials[$field['key']] = $value;
        }
        $officeId = isset($data['office_id']) ? (int) Office::query()->withoutGlobalScopes()->where('agency_id', $this->agency()->id)->whereKey($data['office_id'])->value('id') ?: null : null;
        $c = $this->connections->connect($this->agency(), $data['crm'], $credentials, $officeId, $this->user($request));

        return back()->with('status', "Connected to {$c->account_name}. Check your team is matched, choose what syncs, then preview the first sync.");
    }

    public function staff(Request $request, int $connection): RedirectResponse
    {
        $data = $request->validate(['links' => ['array'], 'links.*' => ['nullable', 'integer']]);
        $this->connections->staff($this->find($connection), $data['links'] ?? [], $this->agency());

        return back()->with('status', 'Team matching saved.');
    }

    public function directions(Request $request, int $connection): RedirectResponse
    {
        $data = $request->validate(['directions' => ['required', 'array'], 'directions.*' => ['string', 'max:12']]);
        $this->connections->directions($this->find($connection), $data['directions'], $this->user($request));

        return back()->with('status', 'Saved.');
    }

    public function preview(int $connection): RedirectResponse
    {
        $this->connections->preview($this->find($connection));

        return back()->with('status', 'Counting what the first sync would do. This takes a minute or two for large databases.');
    }

    public function start(Request $request, int $connection): RedirectResponse
    {
        $this->connections->start($this->find($connection), $this->user($request));

        return back()->with('status', 'The first sync has started. You can leave this page; it carries on by itself.');
    }

    public function undo(Request $request, int $connection): RedirectResponse
    {
        $out = $this->connections->undo($this->find($connection), $this->user($request));

        return back()->with('status', "Undone: {$out['removed']} records removed from ".Brand::name()." and {$out['restored']} put back as they were. Syncing is paused."
            .($out['left_in_crm'] > 0 ? " {$out['left_in_crm']} records ".Brand::name().' added to your CRM are still there; the sync log lists them.' : ''));
    }

    public function pause(Request $request, int $connection): RedirectResponse
    {
        $this->connections->pause($this->find($connection), $request->boolean('paused'), $this->user($request));

        return back()->with('status', $request->boolean('paused') ? 'Paused. Changes wait until you turn syncing back on.' : 'Syncing again.');
    }

    public function destroy(Request $request, int $connection): RedirectResponse
    {
        $this->connections->disconnect($this->find($connection), $this->user($request));

        return back()->with('status', 'Disconnected. Records already synced stay in both places.');
    }

    public function recheck(int $connection): RedirectResponse
    {
        $lines = $this->connections->recheck($this->find($connection));

        return back()->with('status', $lines === [] ? 'Nothing to compare.' : implode(' ', $lines));
    }

    public function retry(int $change): RedirectResponse
    {
        $model = CrmChange::query()->whereKey($change)->whereIn('crm_connection_id', $this->ids())->firstOrFail();
        $this->connections->retry($model);

        return back()->with('status', 'Sent again. The log shows the result.');
    }

    public function swap(Request $request, int $conflict): RedirectResponse
    {
        $model = CrmConflict::query()->whereKey($conflict)->whereIn('crm_connection_id', $this->ids())->firstOrFail();
        $this->connections->swap($model, $this->user($request));

        return back()->with('status', 'Done: the other value is now used on both sides.');
    }

    public function review(Request $request, int $review): RedirectResponse
    {
        $data = $request->validate(['outcome' => ['required', Rule::in(['merged', 'separate', 'restore', 'archived', 'kept'])]]);
        $model = CrmReview::query()->whereKey($review)->whereIn('crm_connection_id', $this->ids())->whereNull('resolved_at')->firstOrFail();
        $this->connections->resolve($model, $data['outcome'], $this->user($request));

        return back()->with('status', 'Done.');
    }

    /** @return array<string, mixed> */
    private function present(CrmConnection $c, Agency $agency): array
    {
        $connector = $this->connectors->for($c->crm);
        $pending = OutboxDelivery::query()->where('consumer', 'crm')->whereIn('status', [OutboxDelivery::PENDING, OutboxDelivery::PROCESSING])
            ->whereHas('event', fn ($q) => $q->where('agency_id', $agency->id))->count();
        $failed = CrmChange::query()->where('crm_connection_id', $c->id)->where('result', 'failed')->where('created_at', '>=', now()->subDays(7))->count();
        $reviews = CrmReview::query()->where('crm_connection_id', $c->id)->whereNull('resolved_at')->latest('id')->limit(50)->get();
        [$tone, $label] = match (true) {
            $c->status === 'paused' => ['neutral', 'Paused'],
            in_array($c->status, ['setup', 'previewing', 'previewed'], true) => ['neutral', 'Not syncing yet'],
            $c->failing_since !== null => ['bad', 'Needs attention'],
            $c->status === 'syncing' => ['busy', 'First sync running ('.number_format((int) ($c->progress['done'] ?? 0)).' records so far)'],
            $pending > 0 => ['busy', "Catching up ({$pending} to go)"],
            default => ['good', 'In step'],
        };

        return [
            'id' => $c->id, 'crm' => $c->crm, 'label' => $connector->label(), 'office' => $c->office_id !== null ? Office::query()->withoutGlobalScopes()->whereKey($c->office_id)->value('name') : null,
            'status' => $c->status, 'state' => ['tone' => $tone, 'label' => $label], 'account_name' => $c->account_name, 'types' => $connector->types(),
            'directions' => array_merge(CrmConnection::DEFAULT_DIRECTIONS, $c->directions ?? []), 'pushes' => $connector->pushesChanges(),
            'staff' => CrmUserLink::query()->where('crm_connection_id', $c->id)->orderBy('name')->get()->map(fn (CrmUserLink $u) => ['remote_id' => $u->remote_id, 'name' => $u->name, 'email' => $u->email, 'user_id' => $u->user_id])->values(),
            'preview' => $c->preview, 'recheck' => $c->progress['recheck'] ?? null,
            // Eagle sends off-market listings to Listing Loop itself: ask who does, so it isn't sent twice (Sprint 14.3).
            'listing_loop' => $c->crm === 'eagle' && AgencyPortalAccount::query()->withoutGlobalScopes()->where('agency_id', $agency->id)
                ->whereIn('portal_id', Portal::query()->where('connector', 'listingloop')->pluck('id'))->exists() ? ($c->directions['listing_loop'] ?? 'unset') : null,
            'first_sync_at' => $c->first_sync_at?->toIso8601String(), 'undo_until' => $c->undo_until?->toIso8601String(),
            'last_success_at' => $c->last_success_at?->toIso8601String(), 'last_error' => $c->failing_since !== null ? $c->last_error : null, 'failed' => $failed,
            'changes' => CrmChange::query()->where('crm_connection_id', $c->id)->latest('id')->limit(40)->get()->map(fn (CrmChange $ch) => [
                'id' => $ch->id, 'at' => $ch->created_at->toIso8601String(), 'direction' => $ch->direction, 'label' => $ch->label, 'result' => $ch->result,
                'message' => $ch->message, 'fix_url' => $ch->fix_url, 'can_retry' => $ch->result === 'failed' && $ch->retry !== null,
            ])->values(),
            'conflicts' => CrmConflict::query()->where('crm_connection_id', $c->id)->whereNull('resolved_at')->where('created_at', '>=', now()->subDays(30))->latest('id')->limit(30)->with('link')->get()->map(fn (CrmConflict $x) => [
                'id' => $x->id, 'field' => $x->field, 'record' => $this->recordLabel($x), 'soldly' => $x->local_value, 'crm' => $x->remote_value, 'kept' => $x->kept, 'at' => $x->created_at->toIso8601String(),
            ])->values(),
            'reviews' => $reviews->map(fn (CrmReview $r) => ['id' => $r->id, 'kind' => $r->kind, 'side' => $r->side, 'summary' => $r->summary, 'at' => $r->created_at->toIso8601String()])->values(),
        ];
    }

    private function recordLabel(CrmConflict $x): string
    {
        $values = $x->link !== null ? ($x->link->local_values ?? []) : [];

        return (string) ($values['name'] ?? trim(($values['street_number'] ?? '').' '.($values['street_name'] ?? '')) ?: 'A record');
    }

    /** @return list<int> */
    private function ids(): array
    {
        return array_values(array_map(intval(...), CrmConnection::query()->where('agency_id', $this->agency()->id)->pluck('id')->all()));
    }

    private function find(int $id): CrmConnection
    {
        return CrmConnection::query()->where('agency_id', $this->agency()->id)->whereKey($id)->where('status', '!=', 'disconnected')->firstOrFail();
    }

    private function agency(): Agency
    {
        return Agency::query()->findOrFail($this->current->id());
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
