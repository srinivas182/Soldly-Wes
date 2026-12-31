<?php

namespace App\Domain\Leads;

use App\Domain\Agency\Directory\AgentDirectory;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Leads\Models\AppraisalMatch;
use App\Domain\Leads\Models\AppraisalMatchAgent;
use App\Domain\Leads\Notifications\AppraisalMatchAccepted;
use App\Domain\Leads\Notifications\AppraisalMatchChooseMore;
use App\Domain\Leads\Notifications\AppraisalMatchNobodyYet;
use App\Domain\Leads\Notifications\AppraisalMatchOffered;
use App\Domain\Leads\Notifications\AppraisalMatchTaken;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\BusinessHours;
use App\Domain\Shared\Settings\Settings;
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

    /** Sprint 71.6: how many agents the owner may choose (HQ sets 3 to 5) and how long they wait before choosing more. */
    public const MAX_SETTING = 'assisted.max_agents';

    public const WAIT_SETTING = 'assisted.wait_minutes';

    /** @var list<int> agents to tell that the request was taken, once the transaction commits */
    private array $others = [];

    public function __construct(
        private readonly AgentDirectory $directory,
        private readonly SellerLeads $leads,
        private readonly AuditLogger $audit,
        private readonly AssistedLeadFees $fees,
    ) {}

    /** How many agents an owner may choose (Sprint 71.6): HQ sets 3 to 5, 3 by default. */
    public function maxChoices(): int
    {
        return max(3, min(5, (int) app(Settings::class)->get(self::MAX_SETTING, 3)));
    }

    /** Business minutes the chosen agents have before the owner is asked to choose more (HQ sets it; 4 hours by default). */
    public function waitMinutes(): int
    {
        return max(30, min(2880, (int) app(Settings::class)->get(self::WAIT_SETTING, self::NOBODY_YET_MINUTES)));
    }

    /**
     * The agents covering a suburb, as cards the owner chooses from: most sales in the last year first.
     *
     * @return list<array<string, mixed>>
     */
    public function choices(Suburb $suburb): array
    {
        $cards = $this->directory->cards($this->directory->forSuburb($suburb)->unique('user_id')->values());
        usort($cards, fn (array $a, array $b) => [$b['sold'], $b['rating'] ?? 0, $b['for_sale']] <=> [$a['sold'], $a['rating'] ?? 0, $a['for_sale']]);

        return $cards;
    }

    /**
     * Opens a request and tells the agents who cover the suburb, or only those the owner chose (Sprint 71.6, at most
     * maxChoices()). Null when nobody covers it.
     *
     * @param  array{name: string, email: string, phone?: string|null, address: string, property_type?: string|null, timing?: string|null, message?: string|null}  $data
     * @param  list<int>  $chosen  agent profile ids the owner picked; empty offers it to every agent covering the suburb
     */
    public function open(Suburb $suburb, array $data, ?User $user, array $chosen = []): ?AppraisalMatch
    {
        $profiles = $this->directory->forSuburb($suburb)->unique('user_id');
        if ($chosen !== []) {
            $profiles = $profiles->whereIn('id', $chosen)->take($this->maxChoices())->values();
        }
        if ($profiles->isEmpty()) {
            return null;
        }
        $match = DB::transaction(function () use ($suburb, $data, $user, $profiles, $chosen): AppraisalMatch {
            $match = AppraisalMatch::query()->create([
                'suburb_id' => $suburb->id, 'user_id' => $user?->id, 'name' => trim($data['name']), 'email' => mb_strtolower(trim($data['email'])),
                'phone' => $data['phone'] ?? null, 'address' => trim($data['address']), 'property_type' => $data['property_type'] ?? null,
                'timing' => $data['timing'] ?? null, 'message' => $data['message'] ?? null, 'status' => 'open', 'chosen_by_owner' => $chosen !== [],
                'due_at' => BusinessHours::addMinutes(now(), $this->waitMinutes(), $suburb->state), 'closes_at' => now()->addDays(self::OPEN_DAYS),
            ]);
            foreach ($profiles as $profile) {
                /** @var AgentProfile $profile */
                $match->agents()->create(['agency_id' => $profile->agency_id, 'user_id' => $profile->user_id, 'status' => 'offered']);
            }

            return $match;
        });
        $this->audit->log('appraisal_match.opened', $match, [], ['agents' => $profiles->count(), 'chosen' => $chosen !== []], $user);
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
                $this->others = array_values(array_map('intval', AppraisalMatchAgent::query()->where('appraisal_match_id', $match->id)->where('status', 'offered')->pluck('user_id')->all()));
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
            // Sprint 71.6: the agents still waiting are told another agent accepted first.
            Notification::send(User::query()->whereIn('id', $this->others)->get(), new AppraisalMatchTaken($match));
            $this->others = [];
        }

        return $result === 'taken' ? 'taken' : 'accepted';
    }

    /**
     * The owner chooses more agents after the first ones didn't accept in time (Sprint 71.6). Only agents who cover the
     * suburb and haven't been asked yet; at most maxChoices() more. Returns how many were asked.
     *
     * @param  list<int>  $chosen  agent profile ids
     */
    public function addAgents(AppraisalMatch $match, array $chosen): int
    {
        if ($match->status !== 'open' || $chosen === []) {
            return 0;
        }
        $asked = AppraisalMatchAgent::query()->where('appraisal_match_id', $match->id)->pluck('user_id')->all();
        $profiles = $this->directory->forSuburb($match->suburb)->unique('user_id')->whereIn('id', $chosen)->whereNotIn('user_id', $asked)->take($this->maxChoices())->values();
        foreach ($profiles as $profile) {
            /** @var AgentProfile $profile */
            $offer = $match->agents()->create(['agency_id' => $profile->agency_id, 'user_id' => $profile->user_id, 'status' => 'offered']);
            $offer->user->notify(new AppraisalMatchOffered($match));
        }
        if ($profiles->isNotEmpty()) {
            $match->forceFill(['owner_told_at' => null, 'due_at' => BusinessHours::addMinutes(now(), $this->waitMinutes(), $match->suburb->state)])->save();
            $this->audit->log('appraisal_match.more_agents', $match, [], ['agents' => $profiles->count()]);
        }

        return $profiles->count();
    }

    /**
     * Agents the owner can still add to an open request: covering the suburb and not asked yet.
     *
     * @return list<array<string, mixed>>
     */
    public function moreChoices(AppraisalMatch $match): array
    {
        $asked = AppraisalMatchAgent::query()->where('appraisal_match_id', $match->id)->pluck('user_id')->all();

        return array_values(array_filter($this->choices($match->suburb), fn (array $card) => ! in_array($this->userIdOf((int) $card['id']), $asked, true)));
    }

    private function userIdOf(int $profileId): ?int
    {
        return AgentProfile::query()->withoutGlobalScopes()->whereKey($profileId)->value('user_id');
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
        AppraisalMatch::query()->with('suburb')->where('status', 'open')->where('accepted_count', 0)->whereNull('owner_told_at')
            ->where(fn ($q) => $q->where('due_at', '<=', now())
                // Sprint 71.6: the owner's chosen agents all said no: ask them to choose more straight away.
                ->orWhere(fn ($q) => $q->where('chosen_by_owner', true)->whereDoesntHave('agents', fn ($a) => $a->where('status', 'offered'))))
            ->each(function (AppraisalMatch $match) use (&$told): void {
                Notification::route('mail', $match->email)->notify($match->chosen_by_owner ? new AppraisalMatchChooseMore($match) : new AppraisalMatchNobodyYet($match));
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
