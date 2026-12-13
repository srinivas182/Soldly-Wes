<?php

namespace App\Domain\Contact\Workspace;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Contact\Contacts;
use App\Domain\Contact\Models\Contact;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who sees which of an agency's contacts (Sprint 33.1, owner decision 13 December 2026).
 *
 * Contacts belong to the agency. Principals and admins see them all. With "team" sharing (the
 * default) agents see every contact except another agent's private ones; with "own" sharing they
 * see the contacts they look after. Either way an agent always sees their own.
 */
class ContactAccess
{
    public const SHARING = ['team' => 'The whole team sees shared contacts', 'own' => 'Each agent sees the contacts they look after'];

    public function seesAll(User $user, Agency $agency): bool
    {
        return in_array($user->roleIn($agency->id), [AgencyRole::Principal, AgencyRole::Admin], true);
    }

    /** @return Builder<Contact> */
    public function visible(User $user, Agency $agency): Builder
    {
        $query = Contacts::owned(['agency_id' => $agency->id, 'owner_user_id' => null]);
        if ($this->seesAll($user, $agency)) {
            return $query;
        }
        if ($agency->contact_sharing === 'own') {
            return $query->where('agent_id', $user->id);
        }

        return $query->where(fn (Builder $q) => $q->where('private', false)->orWhere('agent_id', $user->id));
    }

    public function find(User $user, Agency $agency, int $id): Contact
    {
        return $this->visible($user, $agency)->whereKey($id)->firstOrFail();
    }
}
