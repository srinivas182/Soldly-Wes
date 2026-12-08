<?php

namespace App\Domain\Agency\Enums;

enum AgencyStatus: string
{
    /** Signed up, licence not yet verified. */
    case Pending = 'pending';
    case Active = 'active';
    case Suspended = 'suspended';
}
