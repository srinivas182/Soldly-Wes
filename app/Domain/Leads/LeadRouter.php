<?php

namespace App\Domain\Leads;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Leads\Models\AgentSetting;
use App\Domain\Leads\Models\LeadAssignment;
use App\Domain\Leads\Models\LeadContext;
use App\Domain\Leads\Models\LeadRoutingRule;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Notifications\LeadAssigned;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\BusinessHours;
use App\Domain\Shared\Outbox\Outbox;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sends every lead to the right agent (Sprint 11.1, decision 2): the listing's agent first, then the
 * agency's own rules in order, then the agent whose territory it is, then in turn among the agents
 * working now. Each lead records which rule placed it and why, and moves to the next agent if the
 * first reply doesn't come within the agency's target in business hours.
 */
class LeadRouter
{
    public function __construct(private readonly AuditLogger $audit, private readonly Outbox $outbox) {}

    /**
     * Who would get this lead, and why, without assigning it.
     *
     * @param  list<int>  $exclude  people who already had it
     * @return array{user: User, rule: string, reason: string}|null
     */
    public function decide(Agency $agency, LeadContext $lead, array $exclude = []): ?array
    {
        $agents = $this->agents($agency);
        $usable = fn (int $userId) => ! in_array($userId, $exclude, true) ? $this->resolve($agents, $userId) : null;

        if ($lead->requestedAgentId !== null && ($pick = $usable($lead->requestedAgentId)) !== null) {
            return $this->answer($pick, 'Asked for by name', $pick['cover'] ? "The owner asked for {$pick['for']}, who is away, so {$pick['user']->name} is covering" : "The owner asked for {$pick['user']->name}");
        }
        if ($lead->listingAgentId !== null && ($pick = $usable($lead->listingAgentId)) !== null) {
            return $this->answer($pick, 'Listing agent', $pick['cover'] ? "{$pick['for']} is the listing agent and is away, so {$pick['user']->name} is covering" : "{$pick['user']->name} is the listing agent");
        }
        foreach (LeadRoutingRule::query()->where('agency_id', $agency->id)->where('active', true)->orderBy('priority')->orderBy('id')->get() as $rule) {
            if (! $rule->matches($lead)) {
                continue;
            }
            $pool = array_values(array_filter(array_map(fn ($id) => $usable((int) $id), $rule->user_ids)));
            if ($pool !== []) {
                $pick = $this->inTurn($pool);

                return $this->answer($pick, $rule->name, "The rule \"{$rule->name}\" matched".(count($pool) > 1 ? ", and it was {$pick['user']->name}'s turn" : ''));
            }
        }
        if ($lead->suburbId !== null) {
            $territory = $agents->filter(fn (AgentSetting $s) => $s->suburbs->contains('id', $lead->suburbId))
                ->filter(fn (AgentSetting $s) => $lead->propertyType === null || $s->property_types === null || $s->property_types === [] || in_array($lead->propertyType, $s->property_types, true));
            $pool = array_values(array_filter($territory->map(fn (AgentSetting $s) => $usable($s->user_id))->all()));
            if ($pool !== []) {
                $pick = $this->inTurn($pool);
                $first = $territory->first();
                $suburb = $first !== null ? ($first->suburbs->firstWhere('id', $lead->suburbId)->name ?? 'The suburb') : 'The suburb';

                return $this->answer($pick, 'Territory', "{$suburb} is in {$pick['user']->name}'s territory");
            }
        }
        $office = $lead->officeId !== null ? $agents->where('office_id', $lead->officeId) : collect();
        foreach ([$office, $agents] as $group) {
            $pool = array_values(array_filter($group->filter(fn (AgentSetting $s) => $s->available())->map(fn (AgentSetting $s) => $usable($s->user_id))->all()));
            if ($pool !== []) {
                $pick = $this->inTurn($pool);

                return $this->answer($pick, 'In turn', "No rule matched, so it went to the next agent working now: {$pick['user']->name}");
            }
        }
        $principal = $agency->principals()->first(fn (User $u) => ! in_array($u->id, $exclude, true));

        return $principal !== null ? ['user' => $principal, 'rule' => 'Principal', 'reason' => 'Nobody else was available, so it went to the principal'] : null;
    }

    /**
     * Assigns a buyer conversation (enquiry) to an agent. $notify is false when another email
     * (the enquiry, the buyer's message, the offer) already tells the agent (Sprint 23.2, AO-03).
     */
    public function conversation(Conversation $conversation, string $source = 'storefront', bool $notify = true): ?LeadAssignment
    {
        if ($conversation->agency_id === null || $conversation->owner_user_id !== null) {
            return null;
        }
        $agency = Agency::query()->find($conversation->agency_id);
        $listing = $conversation->listing;
        if ($agency === null) {
            return null;
        }
        $context = new LeadContext(
            source: $source,
            suburbId: $listing?->suburb_id,
            propertyType: $listing !== null ? strtolower($listing->property_type) : null,
            price: $listing->price_max ?? $listing?->price_min,
            listingAgentId: $listing?->lead_agent_id,
            officeId: $listing?->office_id,
            state: (string) ($listing->state ?? $this->state($agency)),
        );

        return $this->assign($agency, 'conversation', $conversation->id, $context, notify: $notify);
    }

    /** Assigns a seller prospect to an agent. */
    public function deal(PipelineDeal $deal, ?int $price = null): ?LeadAssignment
    {
        $agency = Agency::query()->find($deal->agency_id);
        if ($agency === null) {
            return null;
        }
        $context = new LeadContext($deal->source, $deal->suburb_id, $deal->property_type, $price ?? $deal->expected_price, null, $deal->office_id,
            strtoupper((string) ($deal->suburb->state ?? $this->state($agency))));

        return $this->assign($agency, 'deal', $deal->id, $context);
    }

    /**
     * @param  list<int>  $exclude
     */
    public function assign(Agency $agency, string $type, int $id, LeadContext $context, array $exclude = [], bool $notify = true): ?LeadAssignment
    {
        $decision = $this->decide($agency, $context, $exclude);
        if ($decision === null) {
            return null;
        }
        $user = $decision['user'];
        $assignment = DB::transaction(function () use ($agency, $type, $id, $context, $decision, $user): LeadAssignment {
            $assignment = LeadAssignment::query()->create([
                'agency_id' => $agency->id, 'lead_type' => $type, 'lead_id' => $id, 'source' => $context->source, 'user_id' => $user->id,
                'rule' => $decision['rule'], 'reason' => $decision['reason'], 'assigned_at' => now(),
                'due_at' => BusinessHours::addMinutes(now(), (int) config('leads.reply_minutes', 15), $context->state),
            ]);
            AgentSetting::query()->firstOrCreate(['agency_id' => $agency->id, 'user_id' => $user->id], ['working' => true])->forceFill(['last_assigned_at' => now()])->save();
            if ($type === 'conversation') {
                Conversation::query()->whereKey($id)->update(['assigned_to' => $user->id]);
            } else {
                PipelineDeal::query()->whereKey($id)->update(['agent_id' => $user->id]);
            }

            return $assignment;
        });
        $this->outbox->record('lead', $assignment->id, 'lead.assigned', ['type' => $type, 'id' => $id, 'user_id' => $user->id], $agency->id);
        if ($notify) {
            $user->notify(new LeadAssigned($assignment, $context->sourceLabel()));
        }

        return $assignment;
    }

    /** The assigned agent replied (or contacted the seller): the clock stops. */
    public function replied(string $type, int $id): void
    {
        LeadAssignment::query()->where('lead_type', $type)->where('lead_id', $id)->whereNull('first_reply_at')->whereNull('moved_at')->update(['first_reply_at' => now(), 'updated_at' => now()]);
    }

    /** Every few minutes: leads past their reply time move to the next agent, and the principal is told. */
    public function tick(): int
    {
        $moved = 0;
        LeadAssignment::query()->whereNull('first_reply_at')->whereNull('moved_at')->where('due_at', '<', now())->orderBy('id')->each(function (LeadAssignment $a) use (&$moved): void {
            // Nothing to answer yet (a booking, an offer taken by phone): the lead waits (Sprint 24.1).
            if ($a->lead_type === 'conversation' && Conversation::query()->whereKey($a->lead_id)->where('status', 'waiting')->whereNull('first_replied_at')->exists()) {
                return;
            }
            $agency = Agency::query()->find($a->agency_id);
            $context = $this->contextFor($a);
            if ($agency === null || $context === null) {
                $a->forceFill(['moved_at' => now(), 'move_reason' => 'The lead is no longer open'])->save();

                return;
            }
            // A conversation that only needed a reply later (a booking, then a question) gets the full
            // reply time from when the buyer wrote, not from when it was assigned (Sprint 24.1).
            if ($a->lead_type === 'conversation') {
                $waiting = Conversation::query()->whereKey($a->lead_id)->value('waiting_since');
                if ($waiting !== null && Carbon::parse($waiting)->gt($a->assigned_at)) {
                    $due = BusinessHours::addMinutes(Carbon::parse($waiting), (int) config('leads.reply_minutes', 15), $context->state);
                    if ($due->isFuture()) {
                        $a->forceFill(['due_at' => $due])->save();

                        return;
                    }
                }
            }
            $before = LeadAssignment::query()->where('lead_type', $a->lead_type)->where('lead_id', $a->lead_id)->pluck('user_id')->map(fn ($v) => (int) $v)->all();
            $before = array_values($before);
            $next = $this->assign($agency, $a->lead_type, $a->lead_id, $context, $before);
            $a->forceFill(['moved_at' => now(), 'moved_to' => $next?->user_id, 'move_reason' => 'No reply within '.(int) config('leads.reply_minutes', 15).' business minutes'])->save();
            $this->outbox->record('lead', $a->id, 'lead.moved', ['to' => $next?->user_id], $agency->id);
            $this->audit->log('lead.moved', null, ['user_id' => $a->user_id], ['user_id' => $next?->user_id, 'lead' => $a->lead_type.':'.$a->lead_id]);
            foreach ($agency->principals() as $principal) {
                if ($principal->id !== $next?->user_id) {
                    $principal->notify(new LeadAssigned($next ?? $a, $context->sourceLabel(), moved: $a));
                }
            }
            $moved++;
        });

        return $moved;
    }

    private function contextFor(LeadAssignment $a): ?LeadContext
    {
        if ($a->lead_type === 'conversation') {
            $c = Conversation::query()->find($a->lead_id);
            if ($c === null || in_array($c->status, ['done', 'closed', 'spam'], true) || $c->first_replied_at !== null) {
                return null;
            }
            $l = $c->listing;

            return new LeadContext($a->source, $l?->suburb_id, $l !== null ? strtolower($l->property_type) : null, $l->price_max ?? $l?->price_min, null, $l?->office_id, (string) ($l->state ?? 'NSW'));
        }
        $d = PipelineDeal::query()->find($a->lead_id);
        if ($d === null || $d->first_contacted_at !== null || $d->stage !== 'new') {
            return null;
        }

        return new LeadContext($a->source, $d->suburb_id, $d->property_type, $d->expected_price, null, $d->office_id, strtoupper((string) ($d->suburb->state ?? 'NSW')));
    }

    /**
     * The agency's agents with their routing settings (anyone without settings counts as working).
     *
     * @return Collection<int, AgentSetting>
     */
    public function agents(Agency $agency): Collection
    {
        $members = $agency->members()->wherePivotIn('role', [AgencyRole::Agent->value, AgencyRole::Principal->value, AgencyRole::Admin->value])->get();
        $settings = AgentSetting::query()->with(['suburbs', 'user'])->where('agency_id', $agency->id)->get()->keyBy('user_id');

        return $members->map(function (User $u) use ($agency, $settings): AgentSetting {
            $s = $settings->get($u->id) ?? new AgentSetting(['agency_id' => $agency->id, 'user_id' => $u->id, 'working' => true]);
            $s->setRelation('user', $u);
            if (! $s->relationLoaded('suburbs')) {
                $s->setRelation('suburbs', new \Illuminate\Database\Eloquent\Collection);
            }

            return $s;
        })->values();
    }

    /**
     * The person who takes a lead meant for this user: them, or their cover while they are away.
     *
     * @param  Collection<int, AgentSetting>  $agents
     * @return array{user: User, setting: AgentSetting, cover: bool, for: string}|null
     */
    private function resolve(Collection $agents, int $userId): ?array
    {
        $s = $agents->firstWhere('user_id', $userId);
        if ($s === null) {
            return null;
        }
        if (! $s->available()) {
            $cover = $s->cover_user_id !== null ? $agents->firstWhere('user_id', $s->cover_user_id) : null;

            return $cover !== null && $cover->available() && ! $this->full($cover) ? ['user' => $cover->user, 'setting' => $cover, 'cover' => true, 'for' => $s->user->name] : null;
        }

        return $this->full($s) ? null : ['user' => $s->user, 'setting' => $s, 'cover' => false, 'for' => $s->user->name];
    }

    private function full(AgentSetting $s): bool
    {
        return $s->lead_cap !== null && LeadAssignment::query()->where('agency_id', $s->agency_id)->where('user_id', $s->user_id)
            ->whereNull('first_reply_at')->whereNull('moved_at')->count() >= $s->lead_cap;
    }

    /**
     * Round robin: whoever was given a lead longest ago.
     *
     * @param  list<array{user: User, setting: AgentSetting, cover: bool, for: string}>  $pool
     * @return array{user: User, setting: AgentSetting, cover: bool, for: string}
     */
    private function inTurn(array $pool): array
    {
        usort($pool, fn ($a, $b) => [$a['setting']->last_assigned_at?->getTimestamp() ?? 0, $a['user']->id] <=> [$b['setting']->last_assigned_at?->getTimestamp() ?? 0, $b['user']->id]);

        return $pool[0];
    }

    /**
     * @param  array{user: User, setting: AgentSetting, cover: bool, for: string}  $pick
     * @return array{user: User, rule: string, reason: string}
     */
    private function answer(array $pick, string $rule, string $reason): array
    {
        return ['user' => $pick['user'], 'rule' => $rule, 'reason' => $reason];
    }

    private function state(Agency $agency): string
    {
        return strtoupper((string) ($agency->licence_state ?? 'NSW'));
    }
}
