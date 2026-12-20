<?php

namespace App\Domain\Leads;

use App\Domain\Agent\Calendar\CalendarSync;
use App\Domain\Leads\Models\Appraisal;
use App\Domain\Leads\Models\PipelineActivity;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Notifications\AppraisalBooked;
use App\Domain\Listing\Models\Listing;
use App\Domain\Network\RevenueShare;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Outbox\Outbox;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * The seller pipeline (Sprint 11.2): stages from lead to settled, activities, appraisal visits,
 * the commission forecast by stage, and nudges for the agent's day. Listings move a prospect along
 * the later stages by themselves.
 */
class Pipeline
{
    /** Listing statuses and the stage they put a linked prospect in. */
    private const FROM_LISTING = ['active' => 'listed', 'under_offer' => 'under_offer', 'sold' => 'sold'];

    public function __construct(private readonly AuditLogger $audit, private readonly Outbox $outbox, private readonly SellerLeads $leads) {}

    public function move(PipelineDeal $deal, string $stage, ?User $by, ?string $lostReason = null): void
    {
        if (! array_key_exists($stage, PipelineDeal::STAGES) || $deal->stage === $stage) {
            return;
        }
        if ($stage === 'lost' && ($lostReason === null || trim($lostReason) === '')) {
            throw ValidationException::withMessages(['lost_reason' => 'Say why it was lost. It helps the agency see patterns.']);
        }
        $from = $deal->stage;
        $deal->forceFill(['stage' => $stage, 'stage_changed_at' => now(), 'lost_reason' => $stage === 'lost' ? trim((string) $lostReason) : null]);
        // The next step moves on with the stage, unless the agent wrote their own (Sprint 25.1).
        // Sprint 50.6: the agency's own next step and timing for the new stage.
        $steps = app(NextSteps::class);
        if ($steps->isDefault($deal->next_action, $deal->agency)) {
            $deal->stage = $stage;
            $next = $steps->suggest($deal);
            $deal->forceFill(['next_action' => $next['text'] ?? null, 'next_action_at' => $next['at'] ?? null]);
        }
        $deal->save();
        $this->activity($deal, $by, 'stage', PipelineDeal::STAGES[$from].' → '.PipelineDeal::STAGES[$stage].($stage === 'lost' ? ': '.trim((string) $lostReason) : ''));
        if ($by !== null) {
            $this->leads->contacted($deal, $by);
        }
        $this->outbox->record('deal', $deal->id, 'deal.stage_changed', ['from' => $from, 'to' => $stage], $deal->agency_id);
        if ($stage === 'settled') {
            app(RevenueShare::class)->dealSettled($deal); // network referral fees and revenue share (Sprint 18.3)
        }
        $this->audit->log('deal.stage_changed', $deal, ['stage' => $from], ['stage' => $stage], $by);
    }

    public function activity(PipelineDeal $deal, ?User $by, string $kind, string $body, ?Carbon $at = null): PipelineActivity
    {
        $activity = $deal->activities()->create(['user_id' => $by?->id, 'kind' => $kind, 'body' => trim($body), 'happened_at' => $at ?? now()]);
        if ($by !== null && in_array($kind, ['call', 'email', 'sms', 'meeting'], true)) {
            $this->leads->contacted($deal, $by);
        }

        return $activity;
    }

    public function bookAppraisal(PipelineDeal $deal, User $agent, Carbon $at, string $location, int $minutes = 45): Appraisal
    {
        if ($at->isPast()) {
            throw ValidationException::withMessages(['starts_at' => 'Choose a time in the future.']);
        }
        CalendarSync::ensureFree($agent->id, $at->copy()->utc(), $at->copy()->utc()->addMinutes($minutes)); // the agent's own calendar (Sprint 14.4)
        $appraisal = $deal->appraisals()->create(['agent_id' => $agent->id, 'starts_at' => $at->utc(), 'minutes' => $minutes, 'location' => $location]);
        $this->activity($deal, $agent, 'appraisal', 'Appraisal booked for '.$at->format('l j F, g:ia'));
        if (in_array($deal->stage, ['new', 'lost'], true)) {
            $this->move($deal, 'appraisal_booked', $agent);
        }
        $this->leads->contacted($deal, $agent);
        if ($deal->email !== null) {
            Notification::route('mail', $deal->email)->notify(new AppraisalBooked($appraisal, false));
        }

        return $appraisal;
    }

    /**
     * @param  list<int>  $done  checklist items ticked
     */
    public function completeAppraisal(Appraisal $appraisal, User $by, string $outcome, array $done, ?int $price): void
    {
        $items = (array) config('leads.appraisal_checklist', []);
        $appraisal->forceFill(['outcome' => trim($outcome), 'completed_at' => now(),
            'checklist' => collect($items)->mapWithKeys(fn ($item, $i) => [(string) $i => in_array($i, $done, true)])->all()])->save();
        $deal = $appraisal->deal;
        if ($price !== null) {
            $deal->forceFill(['expected_price' => $price])->save();
        }
        $this->activity($deal, $by, 'appraisal', 'Appraisal done: '.trim($outcome));
        if (in_array($deal->stage, ['new', 'appraisal_booked'], true)) {
            $this->move($deal, 'appraised', $by);
        }
    }

    /** A day before each appraisal, the owner gets a reminder. */
    public function remind(): int
    {
        $n = 0;
        Appraisal::query()->with('deal')->whereNull('reminded_at')->whereNull('cancelled_at')->whereNull('completed_at')
            ->whereBetween('starts_at', [now(), now()->addDay()])->each(function (Appraisal $a) use (&$n): void {
                if ($a->deal->email !== null) {
                    Notification::route('mail', $a->deal->email)->notify(new AppraisalBooked($a, true));
                }
                $a->forceFill(['reminded_at' => now()])->save();
                $n++;
            });

        return $n;
    }

    /** A listing's status moves the prospect linked to it. */
    public function listingChanged(Listing $listing, string $to): void
    {
        $stage = self::FROM_LISTING[$to] ?? null;
        if ($stage === null) {
            return;
        }
        PipelineDeal::query()->where('listing_id', $listing->id)->whereNotIn('stage', ['lost', 'settled'])->get()->each(function (PipelineDeal $deal) use ($stage): void {
            if (array_search($stage, array_keys(PipelineDeal::STAGES), true) > array_search($deal->stage, array_keys(PipelineDeal::STAGES), true)) {
                $this->move($deal, $stage, null);
            }
        });
    }

    public function settled(int $listingId): void
    {
        PipelineDeal::query()->where('listing_id', $listingId)->whereNotIn('stage', ['lost', 'settled'])->get()->each(fn (PipelineDeal $d) => $this->move($d, 'settled', null));
    }

    /**
     * Expected commission by stage, weighted by how likely each stage is to sell (decision 7).
     *
     * @param  Builder<PipelineDeal>  $deals
     * @return array{stages: list<array{stage: string, label: string, deals: int, commission: int, weighted: int}>, weighted: int, open: int}
     */
    public function forecast(Builder $deals): array
    {
        $weights = (array) config('leads.stage_weights');
        $rows = (clone $deals)->whereNotIn('stage', ['lost', 'settled'])->get();
        $stages = [];
        foreach (PipelineDeal::STAGES as $key => $label) {
            if (in_array($key, ['lost', 'settled'], true)) {
                continue;
            }
            $in = $rows->where('stage', $key);
            $commission = (int) $in->sum(fn (PipelineDeal $d) => $d->commissionCents() ?? 0);
            $stages[] = ['stage' => $key, 'label' => $label, 'deals' => $in->count(), 'commission' => $commission, 'weighted' => (int) round($commission * (float) ($weights[$key] ?? 0))];
        }

        return ['stages' => $stages, 'weighted' => array_sum(array_column($stages, 'weighted')), 'open' => $rows->count()];
    }

    /**
     * Pipeline nudges for the dashboard (agents: their own; principals: the agency's).
     *
     * @param  Builder<PipelineDeal>  $deals
     * @return list<array{key: string, tone: string, title: string, detail: string|null, href: string|null, label: string}>
     */
    public function actions(Builder $deals, string $area): array
    {
        $open = (clone $deals)->whereNotIn('stage', ['lost', 'sold', 'settled'])->get();
        $actions = [];
        $due = $open->filter(fn (PipelineDeal $d) => $d->next_action_at !== null && $d->next_action_at->isBefore(now()->endOfDay()))->sortBy('next_action_at');
        foreach ($due->take(5) as $d) {
            $actions[] = ['key' => 'deal-due-'.$d->id, 'tone' => $d->next_action_at?->isPast() ? 'red' : 'orange', 'title' => ($d->next_action ?? 'Follow up').': '.$d->name,
                'detail' => $d->address, 'href' => "/{$area}/pipeline/{$d->id}", 'label' => 'Open'];
        }
        $nothing = $open->filter(fn (PipelineDeal $d) => $d->next_action_at === null && $d->stage !== 'new');
        if ($nothing->isNotEmpty()) {
            $actions[] = ['key' => 'deal-no-next', 'tone' => 'orange', 'title' => $nothing->count() === 1 ? '1 prospect has no next step' : $nothing->count().' prospects have no next step',
                'detail' => $nothing->take(3)->pluck('name')->implode(', '), 'href' => "/{$area}/pipeline", 'label' => 'Plan them'];
        }
        $days = (int) config('leads.proposal_nudge_days', 2);
        foreach ($open->filter(fn (PipelineDeal $d) => $d->stage === 'appraised' && $d->stage_changed_at !== null && $d->stage_changed_at->isBefore(now()->subDays($days)))->take(3) as $d) {
            $actions[] = ['key' => 'deal-proposal-'.$d->id, 'tone' => 'orange', 'title' => 'Send a proposal to '.$d->name,
                'detail' => "Appraised more than {$days} days ago: {$d->address}", 'href' => "/{$area}/pipeline/{$d->id}", 'label' => 'Send a proposal'];
        }

        return $actions;
    }
}
