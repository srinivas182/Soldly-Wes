<?php

namespace App\Domain\Leads;

use App\Domain\Agency\Directory\AgentDirectory;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Leads\Models\AppraisalMatch;
use App\Domain\Leads\Models\AppraisalMatchAgent;
use App\Domain\Leads\Notifications\AppraisalMatchAccepted;
use App\Domain\Leads\Notifications\AppraisalMatchNobodyYet;
use App\Domain\Leads\Notifications\AppraisalMatchOffered;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\BusinessHours;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * "Match me with agents" (Sprint 29.5): the owner gives their suburb; every directory agent who
 * covers it is told, seeing only the suburb, the type of home and the timing; the first to accept get the
 * owner's details as an appraisal lead in their Pipeline: three while leads are free, one when HQ charges a
 * lead fee (Sprint 70.1, see AssistedLeadFees).
 */
class AppraisalMatches
{
    /** The owner hears after this many business minutes if nobody has accepted yet. */
    public const NOBODY_YET_MINUTES = 240;

    /** Requests close after this many days. */
    public const OPEN_DAYS = 7;

    public function __construct(
        private readonly AgentDirectory $directory,
        private readonly SellerLeads $leads,
        private readonly AuditLogger $audit,
        private readonly AssistedLeadFees $fees,
    ) {}

    /**
     * Opens a request and tells the agents who cover the suburb. Null when nobody covers it.
     *
     * @param  array{name: string, email: string, phone?: string|null, address: string, property_type?: string|null, timing?: string|null, message?: string|null}  $data
     */
    public function open(Suburb $suburb, array $data, ?User $user): ?AppraisalMatch
    {
        $profiles = $this->directory->forSuburb($suburb)->unique('user_id');
        if ($profiles->isEmpty()) {
            return null;
        }
        $match = DB::transaction(function () use ($suburb, $data, $user, $profiles): AppraisalMatch {
            $match = AppraisalMatch::query()->create([
                'suburb_id' => $suburb->id, 'user_id' => $user?->id, 'name' => trim($data['name']), 'email' => mb_strtolower(trim($data['email'])),
                'phone' => $data['phone'] ?? null, 'address' => trim($data['address']), 'property_type' => $data['property_type'] ?? null,
                'timing' => $data['timing'] ?? null, 'message' => $data['message'] ?? null, 'status' => 'open',
                'due_at' => BusinessHours::addMinutes(now(), self::NOBODY_YET_MINUTES, $suburb->state), 'closes_at' => now()->addDays(self::OPEN_DAYS),
            ]);
            foreach ($profiles as $profile) {
                /** @var AgentProfile $profile */
                $match->agents()->create(['agency_id' => $profile->agency_id, 'user_id' => $profile->user_id, 'status' => 'offered']);
            }

            return $match;
        });
        $this->audit->log('appraisal_match.opened', $match, [], ['agents' => $profiles->count()], $user);
        foreach ($match->agents()->with('user')->get() as $offer) {
            $offer->user->notify(new AppraisalMatchOffered($match));
        }

        return $match;
    }

    /**
     * An agent accepts. Returns "accepted", or "taken" when others were first or the
     * request has closed.
     */
    public function accept(AppraisalMatchAgent $offer, User $agent): string
    {
        abort_unless($offer->user_id === $agent->id, 403);
        $result = DB::transaction(function () use ($offer): string {
            /** @var AppraisalMatch $match */
            $match = AppraisalMatch::query()->lockForUpdate()->findOrFail($offer->appraisal_match_id);
            $offer = AppraisalMatchAgent::query()->lockForUpdate()->findOrFail($offer->id);
            if ($offer->status === 'accepted') {
                return 'again';
            }
            if ($match->status !== 'open' || $offer->status !== 'offered') {
                return 'taken';
            }
            $agency = Agency::query()->findOrFail($offer->agency_id);
            $deal = $this->leads->directAppraisal($agency, $offer->user_id, [
                'name' => $match->name, 'email' => $match->email, 'phone' => $match->phone,
                'address' => $match->address, 'suburb_id' => $match->suburb_id, 'property_type' => $match->property_type,
                'timing' => $match->timing, 'message' => $match->message,
            ], null);
            $offer->forceFill(['status' => 'accepted', 'answered_at' => now(), 'pipeline_deal_id' => $deal->id]);
            $this->fees->owe($offer); // Sprint 70.1: paid leads go to the first agency to accept
            $offer->save();
            $match->accepted_count++;
            if ($match->accepted_count >= AppraisalMatch::places()) {
                $match->status = 'filled';
                AppraisalMatchAgent::query()->where('appraisal_match_id', $match->id)->where('status', 'offered')->update(['status' => 'taken', 'updated_at' => now()]);
            }
            $match->save();

            return 'new';
        });
        if ($result === 'new') {
            $this->fees->bill($offer->refresh());
            $match = AppraisalMatch::query()->findOrFail($offer->appraisal_match_id);
            Notification::route('mail', $match->email)->notify(new AppraisalMatchAccepted($match, $agent, Agency::query()->findOrFail($offer->agency_id)));
            $this->audit->log('appraisal_match.accepted', $match, [], ['user_id' => $agent->id], $agent);
        }

        return $result === 'taken' ? 'taken' : 'accepted';
    }

    public function decline(AppraisalMatchAgent $offer, User $agent): void
    {
        abort_unless($offer->user_id === $agent->id, 403);
        if ($offer->status === 'offered') {
            $offer->forceFill(['status' => 'declined', 'answered_at' => now()])->save();
        }
    }

    /**
     * Every 15 minutes: tells owners nobody has accepted yet (once), and closes old requests.
     *
     * @return array{told: int, closed: int}
     */
    public function tick(): array
    {
        $told = 0;
        AppraisalMatch::query()->with('suburb')->where('status', 'open')->where('accepted_count', 0)->whereNull('owner_told_at')->where('due_at', '<=', now())
            ->each(function (AppraisalMatch $match) use (&$told): void {
                Notification::route('mail', $match->email)->notify(new AppraisalMatchNobodyYet($match));
                $match->forceFill(['owner_told_at' => now()])->save();
                $told++;
            });
        $closed = 0;
        AppraisalMatch::query()->where('status', 'open')->where('closes_at', '<=', now())->each(function (AppraisalMatch $match) use (&$closed): void {
            $match->forceFill(['status' => 'closed'])->save();
            AppraisalMatchAgent::query()->where('appraisal_match_id', $match->id)->where('status', 'offered')->update(['status' => 'taken', 'updated_at' => now()]);
            $closed++;
        });

        return ['told' => $told, 'closed' => $closed];
    }
}
