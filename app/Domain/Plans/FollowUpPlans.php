<?php

namespace App\Domain\Plans;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agent\Tasks;
use App\Domain\AgentTools\AgentTools;
use App\Domain\Contact\Contacts;
use App\Domain\Contact\Models\Contact;
use App\Domain\Inbox\Inbox;
use App\Domain\Inspection\InspectionTimes;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Follow-up plans (Sprint 33.4): a trigger, then steps (email, text, task, wait), sent from the
 * agent through the inbox so replies come back to them, and stopped the moment the person
 * replies, books, makes an offer or unsubscribes.
 */
class FollowUpPlans
{
    public const MAX_STEPS = 12;

    /** One automated message per person a day, across every plan. */
    public const DAILY_GAP_HOURS = 20;

    public function __construct(private readonly Inbox $inbox, private readonly Tasks $tasks, private readonly Contacts $contacts, private readonly AuditLogger $audit) {}

    /** The ready-made plans, made the first time an agency looks (held until approved). */
    public function ensureLibrary(Agency $agency): void
    {
        $off = (array) app(Settings::class)->get('plans.library_off', []); // HQ leaves some out for new agencies (Sprint 33.9)
        foreach (array_diff_key(PlanLibrary::plans(), array_flip($off)) as $key => $plan) {
            FollowUpPlan::query()->firstOrCreate(['agency_id' => $agency->id, 'key' => $key], ['name' => $plan['name'], 'trigger' => $plan['trigger'], 'steps' => $plan['steps'], 'active' => true]);
        }
    }

    /** @return Collection<int, FollowUpPlan> the agency's plans and this agent's own */
    public function visible(Agency $agency, User $user, bool $all = false): Collection
    {
        $this->ensureLibrary($agency);

        return FollowUpPlan::query()->where('agency_id', $agency->id)
            ->when(! $all, fn ($q) => $q->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $user->id)))
            ->orderByRaw('user_id is not null')->orderBy('name')->get();
    }

    /**
     * Create or change a plan. Changing the wording sends it back for approval, unless a principal
     * made the change.
     *
     * @param  array{name: string, trigger: string, steps: list<array<string, mixed>>}  $data
     */
    public function save(Agency $agency, User $by, array $data, ?FollowUpPlan $plan = null): FollowUpPlan
    {
        $steps = $this->cleanSteps($data['steps']);
        if (! array_key_exists($data['trigger'], PlanLibrary::TRIGGERS)) {
            throw ValidationException::withMessages(['trigger' => 'Choose what starts the plan.']);
        }
        $principal = $this->canApprove($by, $agency->id);
        $plan ??= new FollowUpPlan(['agency_id' => $agency->id, 'user_id' => $principal ? null : $by->id, 'active' => true]);
        $changed = ! $plan->exists || $plan->steps !== $steps || $plan->name !== trim($data['name']);
        $plan->fill(['name' => mb_substr(trim($data['name']), 0, 120), 'trigger' => $data['trigger'], 'steps' => $steps]);
        if ($changed) {
            $plan->forceFill($principal ? ['approved_at' => now(), 'approved_by' => $by->id] : ['approved_at' => null, 'approved_by' => null]);
        }
        $plan->save();
        $this->audit->log('plan.saved', $agency, [], ['plan' => $plan->id, 'approved' => $plan->approved_at !== null], $by);

        return $plan;
    }

    public function approve(FollowUpPlan $plan, User $by): void
    {
        abort_unless($this->canApprove($by, $plan->agency_id), 403);
        $plan->forceFill(['approved_at' => now(), 'approved_by' => $by->id])->save();
        $this->audit->log('plan.approved', Agency::query()->find($plan->agency_id), [], ['plan' => $plan->id], $by);
    }

    public function canApprove(User $user, int $agencyId): bool
    {
        return in_array($user->roleIn($agencyId), [AgencyRole::Principal, AgencyRole::Admin], true);
    }

    /**
     * Start someone on a plan. Nothing happens when the plan is off or not approved yet, or they
     * are already on it.
     */
    public function enrol(FollowUpPlan $plan, Contact $contact, ?int $agentId, ?int $listingId = null, ?int $dealId = null): ?PlanEnrolment
    {
        if (! $plan->sends() || $contact->agency_id !== $plan->agency_id || $contact->merged_into_id !== null) {
            return null;
        }
        if (! app(AgentTools::class)->enabled($plan->agency_id, $agentId ?? $contact->agent_id, 'plans')) {
            return null; // switched off for this agent (Sprint 33.9)
        }
        if (PlanEnrolment::query()->where('follow_up_plan_id', $plan->id)->where('contact_id', $contact->id)->where(fn ($q) => $q->where('status', 'active')->orWhere('started_at', '>=', now()->subDays(30)))->exists()) {
            return null; // on it already, or went through it in the last month
        }

        return PlanEnrolment::query()->create([
            'agency_id' => $plan->agency_id, 'follow_up_plan_id' => $plan->id, 'contact_id' => $contact->id, 'agent_id' => $agentId ?? $contact->agent_id,
            'listing_id' => $listingId, 'pipeline_deal_id' => $dealId, 'step' => 0, 'next_at' => now(), 'status' => 'active', 'started_at' => now(),
        ]);
    }

    /**
     * Something happened: start everyone it applies to on the matching plans.
     *
     * @return int how many enrolments started
     */
    public function trigger(int $agencyId, string $trigger, Contact $contact, ?int $agentId, ?int $listingId = null, ?int $dealId = null): int
    {
        $count = 0;
        $plans = FollowUpPlan::query()->where('agency_id', $agencyId)->where('trigger', $trigger)->where('active', true)->whereNotNull('approved_at')
            ->where(fn ($q) => $q->whereNull('user_id')->when($agentId !== null, fn ($q) => $q->orWhere('user_id', $agentId)))->get();
        foreach ($plans as $plan) {
            $count += $this->enrol($plan, $contact, $agentId, $listingId, $dealId) !== null ? 1 : 0;
        }

        return $count;
    }

    public function stop(PlanEnrolment $enrolment, string $reason): void
    {
        if ($enrolment->status === 'active') {
            $enrolment->forceFill(['status' => 'stopped', 'stop_reason' => mb_substr($reason, 0, 120), 'next_at' => null])->save();
        }
    }

    /** The person unsubscribed from a plan's email: no more marketing from anyone, and their plans stop. */
    public function unsubscribe(PlanEnrolment $enrolment): void
    {
        $this->contacts->optOut($enrolment->contact);
        PlanEnrolment::query()->where('contact_id', $enrolment->contact_id)->where('status', 'active')->get()->each(fn (PlanEnrolment $e) => $this->stop($e, 'Unsubscribed'));
    }

    /** Every few minutes: the steps that are due. Returns how many steps ran. */
    public function run(int $limit = 200): int
    {
        $ran = 0;
        foreach (PlanEnrolment::query()->with(['plan', 'contact'])->where('status', 'active')->where('next_at', '<=', now())->orderBy('next_at')->limit($limit)->get() as $enrolment) {
            try {
                $ran += $this->advance($enrolment);
            } catch (Throwable $e) {
                report($e);
                $enrolment->forceFill(['next_at' => now()->addHour()])->save(); // try again later
            }
        }

        return $ran;
    }

    /**
     * Hourly: the triggers that come from time passing rather than an event.
     *
     * @return int enrolments started
     */
    public function scan(): int
    {
        $count = 0;
        // Appraised a week ago and not listed.
        foreach (DB::table('pipeline_deals')->where('stage', 'appraised')->whereNull('listing_id')->whereNotNull('contact_id')
            ->whereBetween('stage_changed_at', [now()->subDays(14), now()->subDays(7)])->get(['agency_id', 'agent_id', 'contact_id', 'id']) as $d) {
            $contact = Contact::query()->find((int) $d->contact_id);
            $count += $contact !== null ? $this->trigger((int) $d->agency_id, 'appraised', $contact, $d->agent_id !== null ? (int) $d->agent_id : null, null, (int) $d->id) : 0;
        }
        // Booked an open home and didn't come.
        foreach (DB::table('inspection_bookings')->join('inspections', 'inspections.id', '=', 'inspection_bookings.inspection_id')->join('listings', 'listings.id', '=', 'inspections.listing_id')
            ->where('inspection_bookings.status', 'no_show')->where('inspections.ends_at', '>=', now()->subDays(2))->whereNotNull('listings.agency_id')
            ->get(['inspection_bookings.contact_id', 'listings.agency_id', 'listings.lead_agent_id', 'listings.id as listing_id']) as $b) {
            $contact = Contact::query()->find((int) $b->contact_id);
            $count += $contact !== null ? $this->trigger((int) $b->agency_id, 'no_show', $contact, $b->lead_agent_id !== null ? (int) $b->lead_agent_id : null, (int) $b->listing_id) : 0;
        }

        return $count;
    }

    /**
     * The people a plan would reach soon, for its preview.
     *
     * @return list<array{id: int, name: string, why: string}>
     */
    public function preview(FollowUpPlan $plan): array
    {
        $rows = match ($plan->trigger) {
            'enquiry' => DB::table('conversations')->where('agency_id', $plan->agency_id)->whereNotNull('listing_id')->latest('created_at')->limit(10)->get(['contact_id'])->map(fn ($r) => [$r->contact_id, 'Enquired recently']),
            'open_home' => DB::table('inspection_attendances')->join('listings', 'listings.id', '=', 'inspection_attendances.listing_id')->where('listings.agency_id', $plan->agency_id)->latest('checked_in_at')->limit(10)->get(['inspection_attendances.contact_id'])->map(fn ($r) => [$r->contact_id, 'Came to an open home recently']),
            'appraised' => DB::table('pipeline_deals')->where('agency_id', $plan->agency_id)->where('stage', 'appraised')->whereNull('listing_id')->whereNotNull('contact_id')->limit(10)->get(['contact_id'])->map(fn ($r) => [$r->contact_id, 'Appraised, not listed']),
            'settled' => DB::table('sales')->join('listings', 'listings.id', '=', 'sales.listing_id')->where('listings.agency_id', $plan->agency_id)->whereNotNull('sales.buyer_contact_id')->latest('sales.settled_at')->limit(10)->get(['sales.buyer_contact_id as contact_id'])->map(fn ($r) => [$r->contact_id, 'Bought through you']),
            default => collect(),
        };
        $names = Contact::query()->whereIn('id', $rows->pluck(0)->unique())->get()->keyBy('id');
        $out = [];
        foreach ($rows->unique(fn (array $r) => $r[0]) as [$id, $why]) {
            if (($c = $names->get((int) $id)) !== null) {
                $out[] = ['id' => $c->id, 'name' => $c->displayName(), 'why' => $why];
            }
        }

        return $out;
    }

    /**
     * The plan card on a contact's page: the plans they're on, and the ones they could be added to.
     *
     * @return array{active: list<array{id: int, plan: string, step: int, steps: int, next_at: string|null}>, available: list<array{id: int, name: string}>}
     */
    public function forContact(Contact $contact, Agency $agency, User $user): array
    {
        $active = PlanEnrolment::query()->with('plan')->where('contact_id', $contact->id)->where('status', 'active')->orderBy('started_at')->get()
            ->map(fn (PlanEnrolment $e) => ['id' => $e->id, 'plan' => $e->plan->name, 'step' => $e->step, 'steps' => count($e->plan->steps), 'next_at' => $e->next_at?->toIso8601String()])->all();

        $available = $this->visible($agency, $user)->filter(fn (FollowUpPlan $p) => $p->sends())->map(fn (FollowUpPlan $p) => ['id' => $p->id, 'name' => $p->name])->all();

        return ['active' => array_values($active), 'available' => array_values($available)];
    }

    /** Runs steps until one waits. Returns how many ran. */
    private function advance(PlanEnrolment $enrolment): int
    {
        $plan = $enrolment->plan;
        $contact = $enrolment->contact;
        if (! $plan->active) {
            $this->stop($enrolment, 'The plan was switched off');

            return 0;
        }
        if (! app(AgentTools::class)->enabled($enrolment->agency_id, $enrolment->agent_id, 'plans')) {
            $this->stop($enrolment, 'Follow-up plans were switched off');

            return 0;
        }
        if (($reason = $this->stopReason($enrolment)) !== null) {
            $this->stop($enrolment, $reason);

            return 0;
        }
        $ran = 0;
        while ($enrolment->status === 'active' && $ran < self::MAX_STEPS) {
            $step = $plan->steps[$enrolment->step] ?? null;
            if ($step === null) {
                $enrolment->forceFill(['status' => 'done', 'next_at' => null])->save();
                break;
            }
            if ($step['type'] === 'wait') {
                $enrolment->forceFill(['step' => $enrolment->step + 1, 'next_at' => now()->addDays(max(1, (int) ($step['days'] ?? 1)))])->save();

                return $ran;
            }
            if (in_array($step['type'], ['email', 'sms'], true) && $this->sentRecently($contact)) {
                $enrolment->forceFill(['next_at' => now()->addHours(self::DAILY_GAP_HOURS)])->save(); // one message a day

                return $ran;
            }
            if ($step['type'] === 'sms') {
                $state = $enrolment->listing_id !== null ? Listing::acrossAgencies()->whereKey($enrolment->listing_id)->value('state') : Agency::query()->whereKey($plan->agency_id)->value('licence_state');
                $state = is_string($state) ? $state : null;
                $when = SendingHours::next(now(), InspectionTimes::forState($state), $state);
                if ($when->gt(now()->addMinute())) {
                    $enrolment->forceFill(['next_at' => $when])->save(); // outside sending hours

                    return $ran;
                }
            }
            $this->runStep($enrolment, $step);
            $enrolment->forceFill(['step' => $enrolment->step + 1, 'next_at' => now()])->save();
            $ran++;
        }

        return $ran;
    }

    /** @param  array<string, mixed>  $step */
    private function runStep(PlanEnrolment $enrolment, array $step): void
    {
        $contact = $enrolment->contact;
        $agent = $this->agent($enrolment);
        $log = fn (string $result, ?string $detail = null) => DB::table('plan_sends')->insert([
            'plan_enrolment_id' => $enrolment->id, 'step' => $enrolment->step, 'type' => (string) $step['type'], 'result' => $result, 'detail' => $detail !== null ? mb_substr($detail, 0, 200) : null, 'created_at' => now(),
        ]);
        if ($agent === null) {
            $log('skipped', 'No agent to send from');

            return;
        }
        $marketing = (bool) ($step['marketing'] ?? false);
        if ($marketing && ($contact->opted_out_at !== null || ! $contact->consents()->where('purpose', 'marketing')->whereNull('withdrawn_at')->exists())) {
            $log('skipped', 'No marketing consent');

            return;
        }
        $merge = $this->merge($enrolment, $agent);
        if ($step['type'] === 'task') {
            $this->tasks->create($enrolment->agency_id, $agent, ['title' => mb_substr($merge((string) ($step['title'] ?? 'Follow up')), 0, 200), 'due_at' => now('Australia/Sydney')->toDateTimeString(),
                'about_type' => 'contact', 'about_id' => $contact->id], 'plan');
            $log('sent', 'Task for '.$agent->name);

            return;
        }
        $channel = $step['type'] === 'sms' ? 'sms' : 'email';
        if ($channel === 'email' && $contact->email === null) {
            $log('skipped', 'No email address');

            return;
        }
        if ($channel === 'sms' && ($contact->mobile === null || $contact->sms_opted_out_at !== null)) {
            $log('skipped', $contact->mobile === null ? 'No mobile' : 'Replied STOP');

            return;
        }
        $listing = $enrolment->listing_id !== null ? Listing::acrossAgencies()->find($enrolment->listing_id) : null;
        $conversation = $this->inbox->conversationFor(['agency_id' => $enrolment->agency_id, 'owner_user_id' => null], $contact, $listing, 'plan', false);
        $meta = ['plan_enrolment' => $enrolment->id];
        if ($channel === 'email') {
            $meta['subject'] = $merge((string) ($step['subject'] ?? ''));
            $meta['unsubscribe'] = URL::signedRoute('plans.unsubscribe', ['enrolment' => $enrolment->id]);
        }
        try {
            $this->inbox->reply($conversation, $agent, $merge((string) ($step['body'] ?? '')), $channel, 'user', $meta, automated: true);
            $log('sent');
        } catch (ValidationException $e) {
            $log('skipped', (string) collect($e->errors())->flatten()->first());
        }
    }

    /** Why the plan should stop now, if it should. */
    private function stopReason(PlanEnrolment $enrolment): ?string
    {
        $since = $enrolment->started_at;
        $contact = $enrolment->contact;
        if (DB::table('messages')->join('conversations', 'conversations.id', '=', 'messages.conversation_id')->where('conversations.contact_id', $contact->id)
            ->where('messages.direction', 'in')->where('messages.created_at', '>', $since)->exists()) {
            return 'They replied';
        }
        if (DB::table('bookings')->where('contact_id', $contact->id)->where('created_at', '>', $since)->exists()) {
            return 'They booked a time';
        }
        if (DB::table('offers')->where('contact_id', $contact->id)->where('created_at', '>', $since)->exists()) {
            return 'They made an offer';
        }
        if ($enrolment->pipeline_deal_id !== null && DB::table('pipeline_deals')->where('id', $enrolment->pipeline_deal_id)->whereNotNull('listing_id')->exists()) {
            return 'Listed';
        }
        $left = array_slice($enrolment->plan->steps, $enrolment->step);
        $sending = array_filter($left, fn (array $s) => $s['type'] !== 'wait');
        if ($contact->opted_out_at !== null && $sending !== [] && array_filter($sending, fn (array $s) => ! ($s['marketing'] ?? false) || $s['type'] === 'task') === []) {
            return 'Unsubscribed';
        }

        return null;
    }

    private function sentRecently(Contact $contact): bool
    {
        return DB::table('plan_sends')->join('plan_enrolments', 'plan_enrolments.id', '=', 'plan_sends.plan_enrolment_id')
            ->where('plan_enrolments.contact_id', $contact->id)->whereIn('plan_sends.type', ['email', 'sms'])->where('plan_sends.result', 'sent')
            ->where('plan_sends.created_at', '>', now()->subHours(self::DAILY_GAP_HOURS))->exists();
    }

    private function agent(PlanEnrolment $enrolment): ?User
    {
        foreach ([$enrolment->agent_id, $enrolment->contact->agent_id] as $id) {
            if ($id !== null && ($user = User::query()->find((int) $id)) !== null && $user->roleIn($enrolment->agency_id) !== null) {
                return $user;
            }
        }
        $principal = DB::table('agency_user')->where('agency_id', $enrolment->agency_id)->where('status', 'active')->where('role', AgencyRole::Principal->value)->value('user_id');

        return $principal !== null ? User::query()->find((int) $principal) : null;
    }

    /** @return callable(string): string */
    private function merge(PlanEnrolment $enrolment, User $agent): callable
    {
        $contact = $enrolment->contact;
        $first = Str::before(trim((string) ($contact->name ?? '')), ' ') ?: 'there';
        $listing = $enrolment->listing_id !== null ? Listing::acrossAgencies()->find($enrolment->listing_id) : null;
        $mobile = DB::table('agent_profiles')->where('agency_id', $enrolment->agency_id)->where('user_id', $agent->id)->value('phone');
        $values = [
            '{first_name}' => $first, '{agent_name}' => $agent->name, '{agent_mobile}' => is_string($mobile) && $mobile !== '' ? $mobile : 'this number',
            '{property}' => $listing?->displayAddress() ?? 'the property', '{agency}' => (string) Agency::query()->whereKey($enrolment->agency_id)->value('name'),
        ];

        return fn (string $text): string => strtr($text, $values);
    }

    /**
     * @param  list<array<string, mixed>>  $steps
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    private function cleanSteps(array $steps): array
    {
        if ($steps === [] || count($steps) > self::MAX_STEPS) {
            throw ValidationException::withMessages(['steps' => 'A plan has 1 to '.self::MAX_STEPS.' steps.']);
        }
        $out = [];
        foreach ($steps as $i => $s) {
            $type = (string) ($s['type'] ?? '');
            $text = fn (string $key, int $max) => mb_substr(trim((string) ($s[$key] ?? '')), 0, $max);
            $clean = match ($type) {
                'email' => ['type' => 'email', 'subject' => $text('subject', 150), 'body' => $text('body', 5000)],
                'sms' => ['type' => 'sms', 'body' => $text('body', 320)],
                'task' => ['type' => 'task', 'title' => $text('title', 200)],
                'wait' => ['type' => 'wait', 'days' => max(1, min(400, (int) ($s['days'] ?? 1)))],
                default => throw ValidationException::withMessages(["steps.$i" => 'Choose email, text, task or wait.']),
            };
            if (($type === 'email' && ($clean['subject'] === '' || $clean['body'] === '')) || ($type === 'sms' && $clean['body'] === '') || ($type === 'task' && $clean['title'] === '')) {
                throw ValidationException::withMessages(["steps.$i" => 'Fill in step '.($i + 1).'.']);
            }
            if ($type !== 'wait' && $type !== 'task' && (bool) ($s['marketing'] ?? false)) {
                $clean['marketing'] = true;
            }
            $out[] = $clean;
        }

        return $out;
    }
}
