<?php

namespace App\Http\Controllers\Leads;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Inbox\InboxAccess;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Leads\Models\LeadAssignment;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Pipeline;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/**
 * New leads (Sprint 50.4): every new buyer enquiry, seller prospect and website message waiting for a first reply,
 * in one queue, with the reply countdown from the lead routing rules and one-tap actions. Agents see their own;
 * principals and admins see the whole agency and each agent's typical reply time.
 */
class NewLeadsController extends Controller
{
    private const CHANNELS = ['web' => 'Website', 'email' => 'Email', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp', 'portal' => 'Portal', 'chat' => 'Chat'];

    public function __construct(private readonly CurrentAgency $current, private readonly InboxAccess $inbox) {}

    public static function routes(string $area): void
    {
        Route::get('new-leads', [static::class, 'index'])->defaults('area', $area)->name('new-leads.index');
        Route::post('new-leads/conversations/{conversation}/not-a-lead', [static::class, 'notALead'])->defaults('area', $area)->whereNumber('conversation')->name('new-leads.not-a-lead');
        Route::post('new-leads/deals/{deal}/not-a-lead', [static::class, 'dealNotALead'])->defaults('area', $area)->whereNumber('deal')->name('new-leads.deal-not-a-lead');
    }

    public function index(Request $request): Response
    {
        $area = $this->area($request);
        $user = $this->user($request);
        $agencyId = (int) $this->current->id();
        $lead = $this->isLead();
        $agentFilter = $lead && $area === 'agency' && $request->filled('agent') ? $request->integer('agent') : null;
        $items = [...$this->deals($request, $agentFilter), ...$this->conversations($user, $area, $agentFilter)];
        usort($items, fn (array $a, array $b) => [$b['overdue'], $a['due_ts'] ?? PHP_INT_MAX, -$a['received_ts']] <=> [$a['overdue'], $b['due_ts'] ?? PHP_INT_MAX, -$b['received_ts']]);

        $history = $this->history($items);
        $items = array_map(fn (array $i) => [...array_diff_key($i, ['due_ts' => 1, 'received_ts' => 1]), 'history' => $history[$i['key']] ?? []], $items);

        return Inertia::render('leads/new-leads', [
            'area' => $area,
            'items' => $items,
            // Sprint 55.1 (owner, 23 Dec 2026): the numbers at the top of the page.
            'stats' => [
                'waiting' => count($items),
                'due_soon' => count(array_filter($items, fn (array $i) => $i['due_at'] !== null && ! $i['overdue'] && strtotime((string) $i['due_at']) <= now()->addHour()->getTimestamp())),
                'overdue' => count(array_filter($items, fn (array $i) => $i['overdue'])),
                'typical_reply' => $this->typicalReply($agencyId, $lead && $area === 'agency' ? null : $user->id),
            ],
            'agents' => $lead && $area === 'agency' ? Agency::query()->findOrFail($agencyId)->members()->orderBy('name')->get(['users.id', 'users.name']) : [],
            'agent' => $agentFilter,
            'replyTimes' => $lead && $area === 'agency' ? $this->replyTimes($agencyId) : [],
        ]);
    }

    /** Spam, or nothing to follow up: the message leaves the queue and the Inbox's "Needs a reply". */
    public function notALead(Request $request, int $conversation): RedirectResponse
    {
        $data = $request->validate(['spam' => ['nullable', 'boolean']]);
        $model = $this->inbox->find($this->user($request), $this->area($request), $conversation);
        $model->forceFill(['status' => ($data['spam'] ?? false) ? 'spam' : 'done', 'waiting_since' => null])->save();
        LeadAssignment::query()->where('lead_type', 'conversation')->where('lead_id', $model->id)->whereNull('first_reply_at')->whereNull('moved_at')
            ->update(['first_reply_at' => now(), 'updated_at' => now()]);

        return back()->with('status', ($model->contact->name ?? 'The message').' is off your list.');
    }

    /** A seller prospect that isn't one: it goes to Lost with the reason, so the forecast stays true. */
    public function dealNotALead(Request $request, int $deal): RedirectResponse
    {
        $model = $this->dealScope($request)->findOrFail($deal);
        app(Pipeline::class)->move($model, 'lost', $this->user($request), 'Not a lead');

        return back()->with('status', "{$model->name} is off your list.");
    }

    /** @return list<array<string, mixed>> */
    private function deals(Request $request, ?int $agent): array
    {
        $rows = $this->dealScope($request)->with(['agent', 'appraisalQr'])->where('stage', 'new')->whereNull('first_contacted_at')
            ->where('created_at', '>=', now()->subDays(60))->when($agent !== null, fn (Builder $q) => $q->where('agent_id', $agent))->latest('id')->limit(200)->get();
        $due = $this->dueTimes('deal', $rows->pluck('id')->all());
        $area = $this->area($request);

        return array_values($rows->map(fn (PipelineDeal $d) => $this->item('seller', 'Seller prospect', $d->id, $d->name, $d->address, $d->sourceLabel(),
            $d->created_at ?? now(), $due[$d->id] ?? null, $d->agent?->name, $d->phone, $d->email, $d->message, [
                'open' => "/{$area}/pipeline?deal={$d->id}", 'deal_id' => $d->id, 'conversation_id' => null, 'contact_id' => $d->contact_id,
                'estimate' => $d->expected_price !== null ? '$'.number_format((int) $d->expected_price) : null,
            ]))->all());
    }

    /** @return list<array<string, mixed>> */
    private function conversations(User $user, string $area, ?int $agent): array
    {
        $rows = $this->inbox->query($user, $area)->with(['contact', 'listing', 'assignee'])->where('status', 'open')->whereNotNull('waiting_since')
            ->when($agent !== null, fn (Builder $q) => $q->where('assigned_to', $agent))->latest('waiting_since')->limit(200)->get();
        $due = $this->dueTimes('conversation', $rows->pluck('id')->all());

        return array_values($rows->map(function (Conversation $c) use ($due, $area) {
            $buyer = $c->listing_id !== null;
            $last = $c->messages()->where('direction', 'in')->latest('id')->value('body');

            return $this->item($buyer ? 'buyer' : 'message', $buyer ? 'Buyer enquiry' : 'Message', $c->id, (string) ($c->contact->name ?? $c->contact->email ?? 'Someone'),
                $buyer ? (string) $c->listing?->displayAddress() : (string) ($c->subject ?? 'Website message'), self::CHANNELS[$c->last_channel] ?? ucfirst($c->last_channel), $c->waiting_since ?? $c->created_at ?? now(),
                $due[$c->id] ?? null, $c->assignee?->name, $c->contact->mobile ?? $c->contact->phone ?? null, $c->contact->email ?? null, is_string($last) ? $last : null, [
                    'open' => "/{$area}/inbox/{$c->id}", 'deal_id' => null, 'conversation_id' => $c->id, 'contact_id' => $c->contact_id, 'estimate' => null,
                ]);
        })->all());
    }

    /**
     * @param  array<string, mixed>  $links
     * @return array<string, mixed>
     */
    private function item(string $type, string $label, int $id, string $name, string $about, string $source, CarbonInterface $received, ?CarbonInterface $due, ?string $agent,
        ?string $phone, ?string $email, ?string $message, array $links): array
    {
        return [
            'key' => "{$type}-{$id}", 'type' => $type, 'label' => $label, 'name' => $name, 'about' => $about, 'source' => $source, 'agent' => $agent,
            'phone' => $phone, 'email' => $email, 'message' => $message !== null ? mb_strimwidth($message, 0, 240, '…') : null,
            'received' => $received->diffForHumans(), 'received_at' => $received->toIso8601String(), 'due_at' => $due?->toIso8601String(),
            'overdue' => $due !== null && $due->isPast(), 'due_ts' => $due?->getTimestamp(), 'received_ts' => $received->getTimestamp(), ...$links,
        ];
    }

    /**
     * What happened to each lead so far: when it came in and who it went to (Sprint 55.1).
     *
     * @param  list<array<string, mixed>>  $items
     * @return array<string, list<array{at: string, text: string}>>
     */
    private function history(array $items): array
    {
        $out = [];
        $byType = ['deal' => [], 'conversation' => []];
        foreach ($items as $i) {
            $out[$i['key']] = [['at' => $this->when((string) $i['received_at']), 'text' => 'Came in from '.$i['source']]];
            if ($i['deal_id'] !== null) {
                $byType['deal'][(int) $i['deal_id']] = $i['key'];
            } elseif ($i['conversation_id'] !== null) {
                $byType['conversation'][(int) $i['conversation_id']] = $i['key'];
            }
        }
        foreach ($byType as $type => $keys) {
            if ($keys === []) {
                continue;
            }
            foreach (LeadAssignment::query()->with('user')->where('lead_type', $type)->whereIn('lead_id', array_keys($keys))->orderBy('assigned_at')->get() as $a) {
                $key = $keys[(int) $a->lead_id];
                $out[$key][] = ['at' => $this->when($a->assigned_at->toIso8601String()), 'text' => 'Given to '.($a->user->name ?? 'an agent').($a->reason !== '' ? " ({$a->reason})" : '')];
                if ($a->moved_at !== null) {
                    $out[$key][] = ['at' => $this->when($a->moved_at->toIso8601String()), 'text' => 'Not answered in time, so it moved on'];
                }
            }
        }

        return $out;
    }

    private function when(string $iso): string
    {
        $t = Carbon::parse($iso)->timezone('Australia/Sydney');

        return ($t->isToday() ? 'Today' : ($t->isYesterday() ? 'Yesterday' : $t->format('D j M'))).' '.$t->format('g:ia');
    }

    /** The typical (median) first reply in minutes over 30 days: the agency's, or one agent's. */
    private function typicalReply(int $agencyId, ?int $userId): ?int
    {
        $times = LeadAssignment::query()->where('agency_id', $agencyId)->when($userId !== null, fn ($q) => $q->where('user_id', $userId))
            ->where('assigned_at', '>=', now()->subDays(30))->whereNotNull('first_reply_at')->get(['assigned_at', 'first_reply_at'])
            ->map(fn (LeadAssignment $a) => max(0, (int) $a->assigned_at->diffInMinutes($a->first_reply_at)))->sort()->values();

        return $times->isEmpty() ? null : (int) $times[intdiv($times->count(), 2)];
    }

    /**
     * When the first reply is due, from the lead routing rules.
     *
     * @param  array<int, mixed>  $ids
     * @return array<int, CarbonInterface>
     */
    private function dueTimes(string $type, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $due = [];
        foreach (LeadAssignment::query()->where('lead_type', $type)->whereIn('lead_id', $ids)->whereNull('first_reply_at')->whereNull('moved_at')->get(['lead_id', 'due_at']) as $a) {
            $due[(int) $a->lead_id] = $a->due_at;
        }

        return $due;
    }

    /**
     * Each agent's typical (median) first reply over the last 30 days.
     *
     * @return list<array{agent: string, minutes: int|null, leads: int}>
     */
    private function replyTimes(int $agencyId): array
    {
        return array_values(LeadAssignment::query()->with('user')->where('agency_id', $agencyId)->where('assigned_at', '>=', now()->subDays(30))->get()->groupBy('user_id')
            ->map(function ($rows) {
                $times = $rows->filter(fn (LeadAssignment $a) => $a->first_reply_at !== null)->map(fn (LeadAssignment $a) => max(0, (int) $a->assigned_at->diffInMinutes($a->first_reply_at)))->sort()->values();

                return ['agent' => (string) $rows->first()?->user?->name, 'minutes' => $times->isEmpty() ? null : (int) $times[intdiv($times->count(), 2)], 'leads' => $rows->count()];
            })->sortBy('agent')->all());
    }

    /** @return Builder<PipelineDeal> */
    private function dealScope(Request $request): Builder
    {
        $query = PipelineDeal::query()->where('agency_id', (int) $this->current->id());
        if ($this->area($request) === 'agent' || ! $this->isLead()) {
            $query->where('agent_id', $this->user($request)->id);
        }

        return $query;
    }

    private function isLead(): bool
    {
        return in_array($this->current->role(), [AgencyRole::Principal, AgencyRole::Admin], true);
    }

    private function area(Request $request): string
    {
        return $request->route('area') === 'agent' ? 'agent' : 'agency';
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
