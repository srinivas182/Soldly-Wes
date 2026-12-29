<?php

namespace App\Domain\Agency\Subscriptions;

use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyInvitation;
use Illuminate\Validation\ValidationException;

/**
 * Plan limits on team members and offices. Agencies without a subscription (set up by the
 * SoldSolo team) are not limited.
 */
class PlanLimits
{
    /**
     * Whether a feature tied to some plans is included. Agencies without a subscription (set up
     * by the SoldSolo team) are not limited; lapsed subscriptions are.
     *
     * @param  list<string>  $slugs
     */
    public function onPlan(Agency $agency, array $slugs): bool
    {
        $sub = $agency->subscription()->with('plan')->first();
        if ($sub === null) {
            return true;
        }

        return in_array($sub->plan->slug ?? '', $slugs, true)
            && in_array($sub->status, [SubscriptionStatus::Active, SubscriptionStatus::Trialing, SubscriptionStatus::PastDue], true);
    }

    /** Team members already counted: active and invited members plus pending invitations. */
    public function members(Agency $agency): int
    {
        return $agency->memberships()->whereIn('status', [MembershipStatus::Active->value, MembershipStatus::Invited->value])->count()
            + AgencyInvitation::query()->where('agency_id', $agency->id)->pending()->count();
    }

    public function canAddMember(Agency $agency): bool
    {
        $max = $agency->subscription?->plan->max_members;

        return $max === null || $this->members($agency) < $max;
    }

    public function canAddOffice(Agency $agency): bool
    {
        $max = $agency->subscription?->plan->max_offices;

        return $max === null || $agency->offices()->count() < $max;
    }

    /**
     * @throws ValidationException
     */
    public function assertCanAddMember(Agency $agency, string $field = 'email'): void
    {
        if (! $this->canAddMember($agency)) {
            $plan = $agency->subscription?->plan;
            throw ValidationException::withMessages([
                $field => $plan?->isSolo() === true
                    ? "{$plan->name} is for one agent. To add your team, move to an agency plan in Billing; you keep your website, contacts and listings." // Sprint 69.1
                    : "Your {$plan?->name} plan includes {$plan?->max_members} team members. Change plan in Billing to add more.",
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    public function assertCanAddOffice(Agency $agency, string $field = 'name'): void
    {
        if (! $this->canAddOffice($agency)) {
            $plan = $agency->subscription?->plan;
            $offices = $plan?->max_offices === 1 ? '1 office' : "{$plan?->max_offices} offices";
            throw ValidationException::withMessages([
                $field => "Your {$plan?->name} plan includes {$offices}. Change plan in Billing to add more.",
            ]);
        }
    }

    /**
     * Whether the agency fits inside another plan (used before a downgrade).
     */
    public function fits(Agency $agency, ?int $maxMembers, ?int $maxOffices): bool
    {
        return ($maxMembers === null || $this->members($agency) <= $maxMembers)
            && ($maxOffices === null || $agency->offices()->count() <= $maxOffices);
    }
}
