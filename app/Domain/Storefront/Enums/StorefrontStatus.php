<?php

namespace App\Domain\Storefront\Enums;

enum StorefrontStatus: string
{
    case Active = 'active';
    /** Not shown to the public (for example while an agency's plan is paused). */
    case Paused = 'paused';
}
