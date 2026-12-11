<?php

namespace App\Domain\Identity\Enums;

/**
 * Roles held by SoldSolo platform staff, across all agencies.
 */
enum PlatformRole: string
{
    /** Full access to everything. Two-step login is required. */
    case SuperAdmin = 'super_admin';

    /** Read-only access across agencies, for helping customers. Two-step login is required. */
    case Support = 'support';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super admin',
            self::Support => 'Support',
        };
    }
}
