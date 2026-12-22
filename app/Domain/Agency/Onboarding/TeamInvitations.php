<?php

namespace App\Domain\Agency\Onboarding;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyInvitation;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Agency\Notifications\TeamInvitation;
use App\Domain\Agency\Seats\AgentSeats;
use App\Domain\Agency\Subscriptions\PlanLimits;
use App\Domain\Listing\Import\ListingImports;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Inviting people to an agency's team, within the plan's member limit. Invitations last
 * 7 days and are accepted by signing in (or signing up) with the invited email address.
 */
class TeamInvitations
{
    public const DAYS = 7;

    public function __construct(private readonly PlanLimits $limits, private readonly AuditLogger $audit) {}

    /**
     * @throws ValidationException
     */
    public function invite(Agency $agency, string $email, AgencyRole $role, User $by): AgencyInvitation
    {
        $email = Str::lower(trim($email));

        if ($role === AgencyRole::Principal && $by->roleIn($agency->id) !== AgencyRole::Principal) {
            throw ValidationException::withMessages(['role' => 'Only a principal can invite another principal.']);
        }

        $member = User::query()->where('email', $email)->first();
        if ($member !== null && $agency->memberships()->where('user_id', $member->id)->where('status', MembershipStatus::Active->value)->exists()) {
            throw ValidationException::withMessages(['email' => 'This person is already on your team.']);
        }

        // Re-inviting replaces the earlier invitation and does not use up another place.
        $agency->invitations()->where('email', $email)->whereNull('accepted_at')->delete();
        $this->limits->assertCanAddMember($agency);

        $token = Str::random(48);
        $invitation = $agency->invitations()->create([
            'email' => $email,
            'role' => $role,
            'token_hash' => hash('sha256', $token),
            'invited_by' => $by->id,
            'expires_at' => now()->addDays(self::DAYS),
        ]);
        $this->audit->log('team.invited', $agency, [], ['email' => $email, 'role' => $role->value], $by);

        Notification::route('mail', $email)->notify(new TeamInvitation($invitation->load(['agency', 'inviter']), $token));

        return $invitation;
    }

    public function find(string $token): ?AgencyInvitation
    {
        return AgencyInvitation::query()->where('token_hash', hash('sha256', $token))->with('agency')->first();
    }

    /**
     * @throws ValidationException
     */
    public function accept(AgencyInvitation $invitation, User $user): void
    {
        if (! $invitation->isPending()) {
            throw ValidationException::withMessages(['invitation' => 'This invitation has expired or has already been used. Ask for a new one.']);
        }
        if (Str::lower($user->email) !== $invitation->email) {
            throw ValidationException::withMessages(['invitation' => "This invitation was sent to {$invitation->email}. Sign in with that email to accept it."]);
        }

        DB::transaction(function () use ($invitation, $user): void {
            $invitation->agency->memberships()->updateOrCreate(['user_id' => $user->id], [
                'role' => $invitation->role,
                'status' => MembershipStatus::Active,
                'invited_by' => $invitation->invited_by,
                'joined_at' => now(),
            ]);
            $invitation->forceFill(['accepted_at' => now()])->save();
        });

        if ($user->email_verified_at === null) {
            // The invitation link proved they can read this inbox.
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        $this->audit->log('team.joined', $invitation->agency, [], ['user_id' => $user->id, 'role' => $invitation->role->value], $user);
        // Sprint 53.6: in an agency where agents pay their own plan, a new agent is set up to pay with their own card
        // (free while the agency's trial lasts; their My plan page asks for the card).
        $agency = $invitation->agency;
        $member = $agency->memberships()->where('user_id', $user->id)->first();
        if ($agency->agents_pay === AgencyMembership::PAID_BY_AGENT && $invitation->role === AgencyRole::Agent && $member !== null && $member->paid_by !== AgencyMembership::PAID_BY_AGENT) {
            app(AgentSeats::class)->set($agency, $member, null, AgencyMembership::PAID_BY_AGENT, $user);
        }
        // Sprint 34.1: an agent invited during a move gets the listings that were theirs in the old system.
        app(ListingImports::class)->assignToNewMember($invitation->agency_id, $user);
    }

    public function revoke(AgencyInvitation $invitation, User $by): void
    {
        $invitation->delete();
        $this->audit->log('team.invitation_revoked', $invitation->agency, ['email' => $invitation->email], [], $by);
    }
}
