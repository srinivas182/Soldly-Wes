<?php

namespace App\Domain\PropertyCard;

use App\Domain\Agency\Models\Agency;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Notifications\CardFromYourAgent;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Sprint 72.8: an agent starts a Property Card at an appraisal, with the owner's yes, walks through the home with
 * them and sends it to the owner. The owner signs in with the same email: "Yes, this is my home" makes it theirs and
 * the agent can no longer open it; "No" deletes it; no answer deletes it 60 days after it was sent. Afterwards the
 * agent shows only as "Your agent", which the owner can change or remove without the agent being told.
 */
class AgentCards
{
    public const ANSWER_DAYS = 60;

    public function __construct(private readonly PropertyCards $cards, private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $details  address, type and sizes, checked by the caller
     */
    public function start(User $agent, PipelineDeal $deal, string $name, string $email, array $details): PropertyCard
    {
        $open = PropertyCard::query()->where('pipeline_deal_id', $deal->id)->whereNull('claimed_at')->whereNull('owner_id')->first();
        if ($open !== null) {
            return $open;
        }
        $card = $this->cards->startFor(null, [...$details, 'agent_id' => $agent->id, 'agency_id' => $deal->agency_id, 'pipeline_deal_id' => $deal->id,
            'invite_name' => $name, 'invite_email' => mb_strtolower(trim($email)), 'owner_said_yes_at' => now()], $agent);
        $this->audit->log('property_card.agent_started', null, [], ['card' => $card->id, 'deal' => $deal->id], $agent);

        return $card;
    }

    /** The agent hands the card over: an email to the owner. Sending again (a typo fixed) sends it again. */
    public function send(PropertyCard $card, User $agent, ?string $email = null): void
    {
        if ($email !== null && $email !== '') {
            $card->invite_email = mb_strtolower(trim($email));
        }
        $card->sent_at = now();
        $card->save();
        $agency = $card->agency_id !== null ? Agency::query()->find($card->agency_id) : null;
        Notification::route('mail', (string) $card->invite_email)->notify(new CardFromYourAgent($card, $agent->name, $agency?->name));
        $this->audit->log('property_card.sent_to_owner', null, [], ['card' => $card->id], $agent);
    }

    /**
     * Cards waiting for this person's yes: sent to their email, which they have confirmed.
     *
     * @return Collection<int, PropertyCard>
     */
    public static function waitingFor(User $user): Collection
    {
        if ($user->email_verified_at === null) {
            return new Collection;
        }

        return PropertyCard::query()->with('agent')->whereNull('owner_id')->whereNull('claimed_at')->whereNotNull('sent_at')
            ->where('invite_email', mb_strtolower((string) $user->email))->latest('sent_at')->get();
    }

    /** "Yes, this is my home" makes it theirs (the agent can no longer open it); "No" deletes it. */
    public function answer(PropertyCard $card, User $owner, bool $yes): void
    {
        abort_unless(self::waitingFor($owner)->contains('id', $card->id), 404);
        if (! $yes) {
            $this->audit->log('property_card.owner_said_no', null, ['card' => $card->id], [], $owner);
            $this->cards->remove($card, $owner);

            return;
        }
        $card->forceFill(['owner_id' => $owner->id, 'claimed_at' => now(), 'invite_email' => null])->save();
        $this->audit->log('property_card.owner_took_it', null, [], ['card' => $card->id], $owner);
    }

    /** The owner changes "Your agent" to another agent on Soldly (by email) or removes it. The agent is not told. */
    public function changeAgent(PropertyCard $card, User $owner, ?string $email): void
    {
        if ($email === null || trim($email) === '') {
            $card->forceFill(['agent_id' => null, 'agency_id' => null])->save();
            $this->audit->log('property_card.agent_removed', null, [], ['card' => $card->id], $owner);

            return;
        }
        $agent = User::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first();
        $agency = $agent !== null ? $agent->agencies()->wherePivot('status', 'active')->first() : null;
        if ($agent === null || $agency === null) {
            throw ValidationException::withMessages(['email' => 'We couldn\'t find an agent with that email. Check it with your agent.']);
        }
        $card->forceFill(['agent_id' => $agent->id, 'agency_id' => $agency->id])->save();
        $this->audit->log('property_card.agent_changed', null, [], ['card' => $card->id], $owner);
    }

    /** No answer: deleted 60 days after it was sent. Cards nobody holds any more (the agent left) go too. */
    public function prune(): int
    {
        $gone = 0;
        PropertyCard::query()->whereNull('owner_id')->whereNull('claimed_at')
            ->where(fn ($q) => $q->where('sent_at', '<=', now()->subDays(self::ANSWER_DAYS))->orWhereNull('agent_id'))
            ->each(function (PropertyCard $card) use (&$gone): void {
                $this->cards->remove($card);
                $gone++;
            });

        return $gone;
    }
}
