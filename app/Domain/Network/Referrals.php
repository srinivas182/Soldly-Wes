<?php

namespace App\Domain\Network;

use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Contact\Contacts;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Models\Listing;
use App\Domain\Network\Models\Network;
use App\Domain\Network\Models\NetworkMember;
use App\Domain\Network\Models\Referral;
use App\Domain\Network\Notifications\NetworkNotice;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Referrals in a network (Sprint 18.3): an agent or anyone else passes on a buyer, seller or
 * landlord; the receiving agent accepts within 48 hours or it goes back to the network.
 */
class Referrals
{
    public const RESPOND_HOURS = 48;

    public function __construct(private readonly Contacts $contacts, private readonly AuditLogger $audit) {}

    /**
     * @param  array{kind: string, client_name: string, client_email?: string|null, client_phone?: string|null, address?: string|null, notes?: string|null, receiver_user_id?: int|null}  $data
     * @param  array{name: string, email: string}|null  $outsider  a referrer who isn't in the network
     */
    public function make(Network $network, array $data, ?NetworkMember $referrer, ?array $outsider = null): Referral
    {
        if (! array_key_exists($data['kind'], Referral::KINDS)) {
            throw ValidationException::withMessages(['kind' => 'Choose buyer, seller or landlord.']);
        }
        if (in_array($data['kind'], ['seller', 'landlord'], true) && blank($data['address'] ?? null)) {
            throw ValidationException::withMessages(['address' => 'Add the address of their property.']);
        }
        $receiver = isset($data['receiver_user_id']) ? (int) $data['receiver_user_id'] : null;
        if ($receiver !== null && ($receiver === $referrer?->user_id || ! $this->canReceive($network->agency_id, $receiver))) {
            throw ValidationException::withMessages(['receiver_user_id' => 'Choose another agent in the network.']);
        }
        $referral = Referral::query()->create([
            'agency_id' => $network->agency_id, 'kind' => $data['kind'], 'referrer_member_id' => $referrer?->id,
            'referrer_name' => $outsider !== null ? trim($outsider['name']) : null, 'referrer_email' => $outsider !== null ? Str::lower(trim($outsider['email'])) : null,
            'receiver_user_id' => $receiver, 'client_name' => trim($data['client_name']), 'client_email' => filled($data['client_email'] ?? null) ? Str::lower(trim((string) $data['client_email'])) : null,
            'client_phone' => $data['client_phone'] ?? null, 'address' => $data['address'] ?? null, 'notes' => filled($data['notes'] ?? null) ? Str::limit(trim(strip_tags((string) $data['notes'])), 2000, '') : null,
            'fee_percent' => $network->referralFee($data['kind']), 'status' => 'offered', 'respond_by' => $receiver !== null ? now()->addHours(self::RESPOND_HOURS) : null,
        ]);
        $this->audit->log('network.referral_made', $network->agency, [], ['referral' => $referral->id, 'kind' => $referral->kind]);
        $receiver !== null ? $this->offer($referral) : $this->toNetwork($referral, 'A new referral needs an agent.');

        return $referral;
    }

    /** The network gives an unassigned referral to an agent. */
    public function assign(Referral $referral, int $userId, User $by): void
    {
        abort_unless($referral->status === 'offered', 422);
        if (! $this->canReceive($referral->agency_id, $userId) || in_array($userId, $referral->declined_by ?? [], true) || $userId === $referral->referrer?->user_id) {
            throw ValidationException::withMessages(['receiver_user_id' => 'Choose another agent.']);
        }
        $referral->forceFill(['receiver_user_id' => $userId, 'respond_by' => now()->addHours(self::RESPOND_HOURS)])->save();
        $this->audit->log('network.referral_assigned', Agency::query()->find($referral->agency_id), [], ['referral' => $referral->id, 'to' => $userId], $by);
        $this->offer($referral);
    }

    /** The receiving agent takes it on: the client is added to their contacts, and sellers and landlords to their pipeline. */
    public function accept(Referral $referral, User $agent): void
    {
        abort_unless($referral->status === 'offered' && $referral->receiver_user_id === $agent->id, 403);
        DB::transaction(function () use ($referral, $agent): void {
            $contact = $this->contacts->match(['agency_id' => $referral->agency_id, 'owner_user_id' => $agent->id], $referral->client_name, $referral->client_email, $referral->client_phone,
                'referral', $referral->kind === 'buyer' ? 'buyer' : 'seller');
            $deal = null;
            if ($referral->kind !== 'buyer') {
                $deal = PipelineDeal::query()->create([
                    'agency_id' => $referral->agency_id, 'agent_id' => $agent->id, 'contact_id' => $contact->id, 'name' => $referral->client_name, 'email' => $referral->client_email,
                    'phone' => $referral->client_phone, 'address' => (string) $referral->address, 'source' => 'referral', 'stage' => 'new',
                    'message' => trim('Referred by '.$referral->referrerName().'. '.($referral->notes ?? '')),
                ]);
                $deal->forceFill(['stage_changed_at' => now()])->save();
            }
            $referral->forceFill(['status' => 'accepted', 'accepted_at' => now(), 'contact_id' => $contact->id, 'deal_id' => $deal?->id])->save();
        });
        $this->audit->log('network.referral_accepted', null, [], ['referral' => $referral->id], $agent);
        $this->tellReferrer($referral, "{$agent->name} has taken on your referral of {$referral->client_name}.");
    }

    public function decline(Referral $referral, User $agent, ?string $note): void
    {
        abort_unless($referral->status === 'offered' && $referral->receiver_user_id === $agent->id, 403);
        $referral->forceFill(['receiver_user_id' => null, 'respond_by' => null, 'decline_note' => filled($note) ? Str::limit(trim((string) $note), 300, '') : null,
            'declined_by' => array_values(array_unique([...($referral->declined_by ?? []), $agent->id]))])->save();
        $this->toNetwork($referral, "{$agent->name} passed on this referral".(filled($note) ? ": {$note}" : '.'));
    }

    /** A referred buyer bought a home in the network: the fee follows that sale. */
    public function convert(Referral $referral, Listing $listing, User $agent): void
    {
        abort_unless($referral->kind === 'buyer' && $referral->status === 'accepted' && $referral->receiver_user_id === $agent->id, 403);
        abort_unless($listing->agency_id === $referral->agency_id, 422);
        $referral->forceFill(['status' => 'converted', 'listing_id' => $listing->id, 'converted_at' => now()])->save();
        $this->audit->log('network.referral_converted', $listing, [], ['referral' => $referral->id], $agent);
    }

    /** Hourly: referrals not answered in time go back to the network. */
    public function expire(): int
    {
        $count = 0;
        Referral::query()->where('status', 'offered')->whereNotNull('receiver_user_id')->where('respond_by', '<', now())->each(function (Referral $referral) use (&$count): void {
            $who = $referral->receiver_user_id;
            $referral->forceFill(['receiver_user_id' => null, 'respond_by' => null, 'declined_by' => array_values(array_unique([...($referral->declined_by ?? []), (int) $who]))])->save();
            $this->toNetwork($referral, 'The agent didn\'t answer within '.self::RESPOND_HOURS.' hours.');
            $count++;
        });

        return $count;
    }

    private function canReceive(int $agencyId, int $userId): bool
    {
        return AgencyMembership::query()->where('agency_id', $agencyId)->where('user_id', $userId)->where('status', MembershipStatus::Active->value)->exists()
            && ! NetworkMember::query()->where('agency_id', $agencyId)->where('user_id', $userId)->whereIn('status', NetworkMember::CURRENT)
                ->where(fn ($q) => $q->where('status', 'paused')->orWhereHas('type', fn ($t) => $t->where('can_list', false)))->exists();
    }

    private function offer(Referral $referral): void
    {
        $referral->receiver?->notify(new NetworkNotice('referral', 'New referral: '.Referral::KINDS[$referral->kind].' '.$referral->client_name, [
            $referral->referrerName().' has referred '.$referral->client_name.' ('.strtolower(Referral::KINDS[$referral->kind]).') to you.',
            'Accept or pass within '.self::RESPOND_HOURS.' hours, or it goes back to the network.',
        ], 'See the referral', url('/agent/referrals')));
    }

    private function toNetwork(Referral $referral, string $why): void
    {
        $network = Network::query()->where('agency_id', $referral->agency_id)->with('agency')->first();
        if ($network !== null) {
            Notification::send($network->agency->principals(), new NetworkNotice('referral_unassigned', 'A referral needs an agent', [
                $why, "{$referral->client_name} ({$referral->kind}), referred by {$referral->referrerName()}.",
            ], 'Choose an agent', url('/agency/network/earnings')));
        }
    }

    private function tellReferrer(Referral $referral, string $line): void
    {
        if ($referral->referrer?->user !== null) {
            $referral->referrer->user->notify(new NetworkNotice('referral_update', 'Your referral: '.$referral->client_name, [$line], 'Your referrals', url('/agent/referrals')));
        } elseif ($referral->referrer_email !== null) {
            Notification::route('mail', $referral->referrer_email)->notify(new NetworkNotice('referral_update', 'Your referral: '.$referral->client_name, [$line]));
        }
    }
}
