<?php

namespace App\Domain\Leads;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Leads\Models\LeadContext;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Notifications\AppraisalToClaim;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\BusinessHours;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * How an agency shares an appraisal request sent to the agency rather than a named agent
 * (Sprint 29.6): by its lead rules (round robin and the rest), first to claim, or always one
 * named agent. With first to claim, every agent is told; if nobody claims within the agency's
 * reply time, the lead rules place it.
 */
class AgencyAppraisals
{
    public const SHARING = [
        'rules' => 'By our lead rules (listing agent, rules, territory, then in turn)',
        'claim' => 'First to claim: every agent is told, the first to claim it gets it',
        'named' => 'Always to one agent',
    ];

    public function __construct(private readonly LeadRouter $router, private readonly AuditLogger $audit) {}

    /** The agent an agency request goes straight to, when the agency names one who is still active. */
    public function namedAgent(Agency $agency): ?int
    {
        if ($agency->appraisal_sharing !== 'named' || $agency->appraisal_agent_id === null) {
            return null;
        }

        return $this->agents($agency)->contains('id', $agency->appraisal_agent_id) ? $agency->appraisal_agent_id : null;
    }

    /** First to claim: leaves the lead unassigned and tells every agent. False when the agency doesn't share that way. */
    public function offerToClaim(Agency $agency, PipelineDeal $deal, string $state): bool
    {
        if ($agency->appraisal_sharing !== 'claim') {
            return false;
        }
        $agents = $this->agents($agency);
        if ($agents->isEmpty()) {
            return false;
        }
        $deal->forceFill(['claim_until' => BusinessHours::addMinutes(now(), (int) config('leads.reply_minutes', 15), $state)])->save();
        foreach ($agents as $agent) {
            $agent->notify(new AppraisalToClaim($deal));
        }

        return true;
    }

    /** An agent claims it. False when someone else already has it. */
    public function claim(PipelineDeal $deal, User $agent): bool
    {
        abort_unless($this->agents(Agency::query()->findOrFail($deal->agency_id))->contains('id', $agent->id), 403);
        $won = DB::transaction(function () use ($deal): bool {
            $fresh = PipelineDeal::query()->lockForUpdate()->findOrFail($deal->id);
            if ($fresh->agent_id !== null || $fresh->claim_until === null) {
                return false;
            }
            $fresh->forceFill(['claim_until' => null])->save();

            return true;
        });
        if ($won) {
            $agency = Agency::query()->findOrFail($deal->agency_id);
            $context = new LeadContext('appraisal_request', $deal->suburb_id, $deal->property_type, null, null, null, strtoupper((string) ($deal->suburb->state ?? 'NSW')), $agent->id);
            $this->router->assign($agency, 'deal', $deal->id, $context);
            $this->audit->log('deal.claimed', $deal, [], [], $agent);
        }

        return $won;
    }

    /**
     * Appraisal requests waiting to be claimed at the agent's agencies.
     *
     * @return Collection<int, PipelineDeal>
     */
    public function waitingFor(User $agent): Collection
    {
        $agencyIds = $agent->agencies()->wherePivot('status', 'active')->pluck('agencies.id')->all();

        return PipelineDeal::query()->with('suburb')->whereIn('agency_id', $agencyIds)
            ->whereNull('agent_id')->whereNotNull('claim_until')->latest('id')->get();
    }

    /** Every 15 minutes: unclaimed requests past their time go to the agency's lead rules. */
    public function tick(): int
    {
        $placed = 0;
        PipelineDeal::query()->whereNull('agent_id')->whereNotNull('claim_until')->where('claim_until', '<=', now())->each(function (PipelineDeal $deal) use (&$placed): void {
            $deal->forceFill(['claim_until' => null])->save();
            $this->router->deal($deal);
            $placed++;
        });

        return $placed;
    }

    /**
     * Active agents, principals and admins who take leads.
     *
     * @return Collection<int, User>
     */
    private function agents(Agency $agency): Collection
    {
        return $agency->members()->wherePivot('status', 'active')
            ->wherePivotIn('role', [AgencyRole::Agent->value, AgencyRole::Principal->value])->get();
    }
}
