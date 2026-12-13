<?php

namespace App\Http\Controllers;

use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Assistant\BuyerAssistant;
use App\Domain\Contact\Phone;
use App\Domain\Inbox\Channels\ChannelRegistry;
use App\Domain\Inbox\Inbox;
use App\Domain\Inbox\InboxAccess;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\Message;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\SavedReplies;
use App\Domain\Inspection\InspectionAccess;
use App\Domain\Listing\Models\Listing;
use App\Domain\Performance\LeadBriefs;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Trust\BankDetails;
use App\Domain\Trust\TrustSignals;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The unified inbox for agencies (principals and admins), agents (their own conversations) and
 * private sellers (their sale). One page: the list on the left, the conversation on the right.
 */
class InboxController extends Controller
{
    public function __construct(
        private readonly InboxAccess $access,
        private readonly Inbox $inbox,
        private readonly SavedReplies $replies,
        private readonly CurrentAgency $current,
    ) {}

    public function index(Request $request): Response
    {
        $area = $this->area($request);

        return $this->page($request, $area, null);
    }

    public function show(Request $request, int $conversation): Response
    {
        $area = $this->area($request);

        return $this->page($request, $area, $this->access->find($this->authUser($request), $area, $conversation));
    }

    public function reply(Request $request, ChannelRegistry $channels, int $conversation): RedirectResponse
    {
        $area = $this->area($request);
        $model = $this->access->find($this->authUser($request), $area, $conversation);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'channel' => ['nullable', Rule::in(array_keys(Message::CHANNELS))],
            'confirm_bank_details' => ['boolean'],
        ]);
        // Bank details: the sender confirms they mean it first (Sprint 17.5).
        if (BankDetails::found((string) $data['body']) && ! ($data['confirm_bank_details'] ?? false)) {
            throw ValidationException::withMessages(['confirm_bank_details' => 'This message has bank details in it. Scammers copy messages like this to redirect deposits. Send it only if you\'re sure, and tell the buyer to check by phone.']);
        }
        $channel = $data['channel'] ?? $model->last_channel;
        abort_unless($channels->has($channel), 422, 'That channel is not available yet.');
        $this->inbox->reply($model, $this->authUser($request), $data['body'], $channel);

        return back()->with('status', 'Sent.');
    }

    public function note(Request $request, int $conversation): RedirectResponse
    {
        $area = $this->area($request);
        $model = $this->access->find($this->authUser($request), $area, $conversation);
        $this->inbox->note($model, $this->authUser($request), (string) $request->validate(['body' => ['required', 'string', 'max:5000']])['body']);

        return back();
    }

    public function update(Request $request, int $conversation): RedirectResponse
    {
        $area = $this->area($request);
        $model = $this->access->find($this->authUser($request), $area, $conversation);
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(array_keys(Conversation::STATUSES))],
            'assigned_to' => ['sometimes', 'nullable', 'integer'],
        ]);
        if (array_key_exists('status', $data)) {
            $this->inbox->setStatus($model, (string) $data['status']);
        }
        if (array_key_exists('assigned_to', $data) && $area !== 'seller') {
            $this->inbox->assign($model, $data['assigned_to'] !== null ? (int) $data['assigned_to'] : null);
        }

        return back();
    }

    /** The seller or agent takes over from the AI assistant in this conversation. */
    public function takeOver(Request $request, BuyerAssistant $assistant, int $conversation): RedirectResponse
    {
        $assistant->takeOver($this->access->find($this->authUser($request), $this->area($request), $conversation));

        return back()->with('status', 'You have taken over. The assistant will not reply to this buyer again.');
    }

    /** Switch the AI assistant on or off for a listing, or (principals) for the agency's listings by default. */
    public function assistant(Request $request, InspectionAccess $listings): RedirectResponse
    {
        $area = $this->area($request);
        $data = $request->validate(['listing' => ['nullable', 'string'], 'enabled' => ['required', 'boolean']]);
        if (($data['listing'] ?? null) === null) {
            abort_unless($area === 'agency', 403);
            $agency = $this->current->get();
            abort_if($agency === null, 404);
            $agency->forceFill(['assistant_enabled' => (bool) $data['enabled']])->save();

            return back()->with('status', $data['enabled'] ? 'The assistant now answers buyers on your listings.' : 'The assistant is off for your listings.');
        }
        $listing = $listings->listings($this->authUser($request), $area)->where('public_id', (string) $data['listing'])->firstOrFail();
        $listing->forceFill(['assistant_enabled' => (bool) $data['enabled']])->saveQuietly();

        return back()->with('status', $data['enabled'] ? 'The assistant now answers buyers for this listing.' : 'The assistant is off for this listing.');
    }

    /** Principals set how quickly their team should answer. */
    public function target(Request $request): RedirectResponse
    {
        $agency = $this->current->get();
        abort_if($agency === null, 404);
        $agency->forceFill(['response_target_minutes' => (int) $request->validate(['minutes' => ['required', 'integer', 'min:5', 'max:1440']])['minutes']])->save();

        return back()->with('status', 'Response target saved.');
    }

    public function storeReply(Request $request): RedirectResponse
    {
        $area = $this->area($request);
        $data = $request->validate(['title' => ['required', 'string', 'max:80'], 'body' => ['required', 'string', 'max:3000']]);
        SavedReply::query()->create([...$this->owner($request, $area), ...$data]);

        return back()->with('status', 'Reply saved.');
    }

    public function destroyReply(Request $request, int $reply): RedirectResponse
    {
        $area = $this->area($request);
        $owner = $this->owner($request, $area);
        SavedReply::query()->where('agency_id', $owner['agency_id'])->where('owner_user_id', $owner['owner_user_id'])->whereKey($reply)->delete();

        return back();
    }

    private function page(Request $request, string $area, ?Conversation $current): Response
    {
        $user = $this->authUser($request);
        $status = (string) $request->query('status', 'open');
        $search = trim((string) $request->query('q', ''));
        $base = $this->access->query($user, $area);
        $counts = (clone $base)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $list = (clone $base)->with(['contact', 'assignee'])
            ->when($status !== 'all', fn (Builder $q) => $q->where('status', $status))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('subject', 'like', "%{$search}%")
                ->orWhereHas('contact', fn (Builder $c) => $c->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")->orWhere('mobile', 'like', '%'.(Phone::normalise($search) ?? $search).'%'))))
            ->orderByRaw('waiting_since is null')->orderBy('waiting_since')->orderByDesc('last_message_at')
            ->limit(100)->get();
        $last = Message::query()->whereIn('id', Message::query()->selectRaw('max(id)')->whereIn('conversation_id', $list->pluck('id'))->where('direction', '!=', 'note')->groupBy('conversation_id'))
            ->get()->keyBy('conversation_id');
        // A conversation whose only entry is a team note (an offer taken by phone) shows the note (Sprint 23.2, AO-04).
        $notes = Message::query()->whereIn('id', Message::query()->selectRaw('max(id)')->whereIn('conversation_id', $list->pluck('id')->diff($last->keys()))->groupBy('conversation_id'))
            ->get()->keyBy('conversation_id');

        $owner = $current !== null ? ['agency_id' => $current->agency_id, 'owner_user_id' => $current->owner_user_id] : $this->owner($request, $area);

        return Inertia::render('inbox', [
            'area' => $area,
            'filters' => ['status' => $status, 'q' => $search],
            'counts' => ['open' => (int) ($counts['open'] ?? 0), 'waiting' => (int) ($counts['waiting'] ?? 0), 'done' => (int) ($counts['done'] ?? 0), 'spam' => (int) ($counts['spam'] ?? 0)],
            'statuses' => Conversation::STATUSES,
            'conversations' => $list->map(fn (Conversation $c) => [
                'id' => $c->id,
                'name' => $c->contact?->displayName() ?? 'Buyer',
                'subject' => $c->subject,
                'status' => $c->status,
                'channel' => $c->last_channel,
                'snippet' => mb_strimwidth((string) ($last->get($c->id) ?? $notes->get($c->id))?->body, 0, 120, '…'),
                'from_buyer' => $last->get($c->id)?->direction === 'in',
                'from' => match (true) {
                    $last->has($c->id) => $last->get($c->id)?->direction === 'in' ? 'buyer' : 'you',
                    $notes->has($c->id) => 'note',
                    default => null,
                },
                'waiting_minutes' => $c->waiting_since !== null ? (int) floor($c->waiting_since->diffInMinutes(now())) : null,
                'last_at' => $c->last_message_at?->toIso8601String(),
                'assignee' => $c->assignee?->name,
            ])->values(),
            'current' => $current !== null ? $this->present($current, $user) : null,
            'team' => $area === 'seller' ? [] : $this->team(),
            'savedReplies' => $current !== null
                ? array_map(fn (array $r) => [...$r, 'filled' => $this->replies->fill($r['body'], $current, $user)], $this->replies->for($owner))
                : $this->replies->for($owner),
            'channels' => array_values(array_filter(['email', 'sms', 'whatsapp'], fn (string $c) => app(ChannelRegistry::class)->has($c))),
            'assistant' => $this->assistantSettings($user, $area),
            'target' => $area === 'seller' ? (int) config('inbox.seller_response_target_minutes') : (int) ($this->current->get()->response_target_minutes ?? config('inbox.response_target_minutes')),
        ]);
    }

    /**
     * @return array{available: bool, agency_default: bool|null, listings: list<array{id: string, address: string, enabled: bool}>}
     */
    private function assistantSettings(User $user, string $area): array
    {
        $listings = app(InspectionAccess::class)->listings($user, $area)->whereIn('status', ['active', 'under_offer', 'pending_approval', 'draft'])->orderBy('id')->limit(50)->get();

        return [
            'available' => app(AiClient::class)->available(),
            'agency_default' => $area === 'agency' ? (bool) $this->current->get()?->assistant_enabled : null,
            'listings' => array_values($listings->map(fn (Listing $l) => ['id' => $l->public_id, 'address' => $l->displayAddress(), 'enabled' => BuyerAssistant::enabledFor($l)])->all()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Conversation $c, User $user): array
    {
        $contact = $c->contact;

        return [
            'id' => $c->id,
            'status' => $c->status,
            'subject' => $c->subject,
            'channel' => $c->last_channel,
            'assigned_to' => $c->assigned_to,
            'waiting_minutes' => $c->waiting_since !== null ? (int) floor($c->waiting_since->diffInMinutes(now())) : null,
            'assistant' => ['state' => $c->assistant_state, 'note' => $c->assistant_note],
            'brief' => $c->owner_user_id === null ? app(LeadBriefs::class)->present('conversation', $c->id) : null, // Sprint 33.7
            'contact' => $contact === null ? null : [
                'id' => $contact->id,
                'name' => $contact->displayName(),
                'email' => $contact->email,
                'mobile' => Phone::display($contact->mobile),
                'opted_out' => $contact->opted_out_at !== null,
                'can_text' => Phone::isMobile($contact->mobile) && $contact->sms_opted_out_at === null,
                'texts_stopped' => $contact->sms_opted_out_at !== null,
                'can_market' => $contact->canMarket(),
                'risk' => app(TrustSignals::class)->riskFor($contact), // fake-buyer warning (Sprint 17.5)
            ],
            'listing' => $c->listing === null ? null : ['id' => $c->listing->public_id, 'address' => $c->listing->displayAddress(), 'status' => $c->listing->status->value],
            'messages' => $c->messages()->with('sender')->orderBy('id')->limit(300)->get()->map(fn (Message $m) => [
                'id' => $m->id,
                'direction' => $m->direction,
                'channel' => $m->channel,
                'body' => ($m->meta['hidden'] ?? false) ? 'Removed by '.Brand::name().'\'s trust team.' : $m->body, // Sprint 17.6
                'sender' => match ($m->sender_kind) {
                    'contact' => $contact?->displayName() ?? 'Buyer',
                    'ai' => 'AI assistant',
                    'system' => Brand::name(),
                    default => $m->sender_user_id === $user->id ? 'You' : ($m->sender->name ?? 'Team'),
                },
                'status' => $m->status,
                'error' => $m->error,
                'source' => is_string($m->meta['source'] ?? null) ? $m->meta['source'] : null,
                'unverified' => (bool) ($m->meta['unverified_sender'] ?? false),
                'bank_details' => (bool) ($m->meta['bank_details'] ?? false), // scam banner (Sprint 17.5)
                'at' => $m->created_at->toIso8601String(),
            ])->values(),
        ];
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function team(): array
    {
        $agency = $this->current->get();

        return $agency === null ? [] : array_values($agency->members()->wherePivot('status', 'active')->orderBy('name')->get(['users.id', 'users.name'])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->all());
    }

    /** agency, agent or seller: set on each route. */
    private function area(Request $request): string
    {
        $area = (string) $request->route('area');
        abort_unless(in_array($area, InboxAccess::AREAS, true), 404);

        return $area;
    }

    /**
     * @return array{agency_id: int|null, owner_user_id: int|null}
     */
    private function owner(Request $request, string $area): array
    {
        if ($area === 'seller') {
            return ['agency_id' => null, 'owner_user_id' => $this->authUser($request)->id];
        }
        $agency = $this->current->get();
        abort_if(! $agency instanceof Agency, 404);

        return ['agency_id' => $agency->id, 'owner_user_id' => null];
    }
}
