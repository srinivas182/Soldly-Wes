<?php

namespace App\Domain\Inbox;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which conversations someone sees, by area: principals and admins see the agency's; agents see
 * those assigned to them or about their listings; private sellers see their own sale's.
 */
class InboxAccess
{
    public const AREAS = ['agency', 'agent', 'seller'];

    public function __construct(private readonly CurrentAgency $current) {}

    /**
     * @return Builder<Conversation>
     */
    public function query(User $user, string $area): Builder
    {
        $query = Conversation::query();
        if ($area === 'seller') {
            return $query->where('owner_user_id', $user->id);
        }
        $agencyId = $this->current->id();
        abort_if($agencyId === null, 404);
        $query->where('agency_id', $agencyId)->whereNull('owner_user_id');
        if ($area === 'agent') {
            $query->where(fn (Builder $q) => $q->where('assigned_to', $user->id)
                ->orWhereIn('listing_id', fn ($s) => $s->select('id')->from('listings')->where('lead_agent_id', $user->id)));
        }

        return $query;
    }

    public function find(User $user, string $area, int $id): Conversation
    {
        return $this->query($user, $area)->with(['contact', 'listing', 'assignee'])->findOrFail($id);
    }

    /** The area a person answers a conversation from, for links in emails. */
    public static function areaFor(User $user, Conversation $conversation): string
    {
        if ($conversation->owner_user_id === $user->id) {
            return 'seller';
        }
        $role = AgencyMembership::query()->where('agency_id', $conversation->agency_id)->where('user_id', $user->id)->value('role');

        return in_array($role, [AgencyRole::Principal->value, AgencyRole::Admin->value, AgencyRole::Principal, AgencyRole::Admin], true) ? 'agency' : 'agent';
    }

    public static function url(User $user, Conversation $conversation): string
    {
        return rtrim((string) config('app.url'), '/').'/'.self::areaFor($user, $conversation).'/inbox/'.$conversation->id;
    }
}
