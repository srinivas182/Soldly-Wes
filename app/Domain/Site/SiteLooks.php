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
        // Sprint 51.7: four more agency designs.
        'urban' => 'Urban',
        'boutique' => 'Boutique',
        'family' => 'Family',
        'newhomes' => 'New homes',
        // Sprint 51.8: agents' own templates.
        'agent-curve' => 'Curve',
        'agent-split' => 'Split',
        'agent-editorial' => 'Editorial',
        'agent-dark' => 'Dark',
        'agent-minimal' => 'Minimal',
        'agent-card' => 'Profile card',
    ];

    /**
     * The looks an agent may choose for their own site; the agency's looks stay the agency's.
     *
     * @return array<string, string>
     */
    public static function forAgents(): array
    {
        return array_filter(self::LOOKS, fn (string $key) => str_starts_with($key, 'agent-'), ARRAY_FILTER_USE_KEY);
    }

    public static function valid(mixed $look): string
    {
        return is_string($look) && isset(self::LOOKS[$look]) ? $look : '';
    }
}
