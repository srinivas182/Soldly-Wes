<?php

namespace App\Domain\Agency\Enums;

/**
 * A person's role inside one agency. The same person can hold different roles at different agencies.
 */
enum AgencyRole: string
{
    case Principal = 'principal';
    case Admin = 'admin';
    case Agent = 'agent';
    case Assistant = 'assistant';

    public function label(): string
    {
        return match ($this) {
            self::Principal => 'Principal',
            self::Admin => 'Admin',
            self::Agent => 'Agent',
            self::Assistant => 'Assistant',
        };
    }

    /** Invite, change and remove team members. */
    public function canManageTeam(): bool
    {
        return in_array($this, [self::Principal, self::Admin], true);
    }

    /** Change agency profile, brand kit, portals and other settings. */
    public function canManageSettings(): bool
    {
        return in_array($this, [self::Principal, self::Admin], true);
    }

    /** Subscription, invoices, payouts and ownership. */
    public function canManageBilling(): bool
    {
        return $this === self::Principal;
    }

    /** Work on listings, enquiries and jobs. */
    public function canSell(): bool
    {
        return $this !== self::Assistant;
    }
}
