<?php

namespace App\Domain\Identity\Enums;

/**
 * Roles held by SoldSolo platform staff, across all agencies.
 */
enum PlatformRole: string
{
    /** Full access to everything. Two-step login is required. */
    case SuperAdmin = 'super_admin';

    /** Sees everything across agencies, and acts only on the customer-service queues (EnsurePlatformStaff::SUPPORT_MAY_CHANGE). Two-step login is required. */
    case Support = 'support';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super admin',
            self::Support => 'Support',
        };
    }
}
