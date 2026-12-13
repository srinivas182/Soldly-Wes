<?php

namespace App\Domain\Site;

/**
 * A page's design (Sprint 30.7b): its fonts, colours, shapes and spacing. Each ready-made template
 * has its own; the agency's brand colour still drives buttons. Empty means the plain builder look.
 */
final class SiteLooks
{
    public const LOOKS = [
        'classic' => 'Classic',
        'modern' => 'Modern',
        'coastal' => 'Coastal',
        'prestige' => 'Prestige',
        'rural' => 'Rural',
        'rentals' => 'Rentals first',
    ];

    public static function valid(mixed $look): string
    {
        return is_string($look) && isset(self::LOOKS[$look]) ? $look : '';
    }
}
