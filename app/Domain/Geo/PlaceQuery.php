<?php

namespace App\Domain\Geo;

/**
 * What someone typed or picked in a suburb box (Sprint 29.4): "Manly", "2095", "Manly 2095" or a
 * picked suggestion such as "Manly NSW 2095". Split into the suburb name and the postcode, so a
 * picked suggestion matches exactly and typed text still works.
 */
final class PlaceQuery
{
    private const STATES = 'NSW|VIC|QLD|SA|WA|TAS|ACT|NT';

    /**
     * @return array{name: string, postcode: string|null}
     */
    public static function parse(string $text): array
    {
        $text = trim($text);
        preg_match('/\b(\d{4})\b/', $text, $m);
        $postcode = $m[1] ?? null;
        $name = (string) preg_replace('/\b(\d{4}|'.self::STATES.')\b|,/i', ' ', $text);
        $name = trim((string) preg_replace('/\s+/', ' ', $name));

        return ['name' => $name, 'postcode' => $postcode];
    }

    /** "%manly%" for a case-insensitive LIKE with "!" as the escape character, or null. */
    public static function like(string $name): ?string
    {
        return $name === '' ? null : '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($name)).'%';
    }
}
