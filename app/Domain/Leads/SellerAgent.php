<?php

namespace App\Domain\Leads;

use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Leads\Models\AppraisalMatch;
use App\Domain\Leads\Models\AppraisalMatchAgent;
use App\Domain\Leads\Notifications\AppraisalMatchOffered;
use App\Domain\Leads\Notifications\SellerChoseAnotherAgent;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * "Your agent" in the private seller's back office (Sprint 70.2): the agent who accepted their request for help,
 * how to reach them, and one free switch. Switching credits the agency's lead fee and offers the seller to the
 * other agents again.
 */
class SellerAgent
{
    public function __construct(private readonly AssistedLeadFees $fees, private readonly AuditLogger $audit) {}

    /** The seller's latest request for an agent: theirs by account, or by the email they used. */
    public function latestMatch(User $seller): ?AppraisalMatch
    {
        return AppraisalMatch::query()->with('suburb')
            ->where(fn ($q) => $q->where('user_id', $seller->id)->orWhere('email', mb_strtolower($seller->email)))
            ->latest('id')->first();
    }

    /**
     * What the seller sees: their agent, or that we're finding one, or nothing yet.
     *
     * @return array<string, mixed>|null
     */
    public function panel(User $seller): ?array
    {
        $match = $this->latestMatch($seller);
        if ($match === null) {
            return null;
        }
        $offer = AppraisalMatchAgent::query()->where('appraisal_match_id', $match->id)->where('status', 'accepted')->with(['user:id,name,email', 'agency:id,name'])
            ->latest('answered_at')->first();
        if ($offer === null) {
            return [
                'state' => $match->status === 'open' ? 'finding' : 'none',
                'suburb' => $match->suburb->name,
                'asked' => $match->created_at?->toIso8601String(),
            ];
        }
        $profile = AgentProfile::query()->withoutGlobalScopes()->where('agency_id', $offer->agency_id)->where('user_id', $offer->user_id)->first();

        return [
            'state' => 'connected',
            'name' => $offer->user->name,
            'agency' => $offer->agency->name,
            'email' => $offer->user->email,
            'phone' => $profile?->phone,
            'since' => $offer->answered_at?->toIso8601String(),
            'canSwitch' => $match->switched_at === null,
        ];
    }

    /**
     * The seller's one free switch. Their current agent is told and the agency's fee is credited; the seller is
     * offered to the other agents who cover their suburb. False when they have already switched or have no agent.
     */
    public function switch(User $seller, ?string $reason): bool
    {
        $match = $this->latestMatch($seller);
        if ($match === null || $match->switched_at !== null) {
            return false;
        }
        $result = DB::transaction(function () use ($match, $reason): ?array {
            $offer = AppraisalMatchAgent::query()->lockForUpdate()->where('appraisal_match_id', $match->id)->where('status', 'accepted')->latest('answered_at')->first();
            if ($offer === null) {
                return null;
            }
            if ($offer->fee_status === 'charged') {
                $this->fees->creditInvoice($offer);
            }
            $offer->forceFill([
                'status' => 'switched',
                'fee_status' => match ($offer->fee_status) {
                    'charged' => 'credited', 'due' => 'waived', default => $offer->fee_status,
                },
                'credit_reason' => $reason !== null && trim($reason) !== '' ? 'Seller switched: '.trim($reason) : 'Seller switched agent',
            ])->save();
            AppraisalMatch::query()->whereKey($match->id)->update(['switched_at' => now()]);

            return ['offer' => $offer, 'reoffered' => $this->fees->reopen($offer)];
        });
        if ($result === null) {
            return false;
        }

        /** @var AppraisalMatchAgent $offer */
        $offer = $result['offer'];
        $offer->user->notify(new SellerChoseAnotherAgent($match, $offer->fee_status === 'credited' || $offer->fee_status === 'waived'));
        $fresh = AppraisalMatch::query()->findOrFail($match->id);
        foreach (AppraisalMatchAgent::query()->whereIn('id', $result['reoffered'])->with('user')->get() as $again) {
            $again->user->notify(new AppraisalMatchOffered($fresh));
        }
        $this->audit->log('appraisal_match.switched', $fresh, [], ['from_offer' => $offer->id, 'reoffered' => count($result['reoffered'])], $seller);

        return true;
    }
}
