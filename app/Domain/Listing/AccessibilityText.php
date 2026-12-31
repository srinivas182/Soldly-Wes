<?php

declare(strict_types=1);

namespace App\Domain\Listing;

use App\Domain\Listing\Models\Listing;

/**
 * The accessibility sentence added to the description sent to portals (Sprint 71.1, Wes's minutes of 31 Dec 2026).
 *
 * realestate.com.au's accessibility filters (April 2024) find homes by words in the description, not by features,
 * so a home whose description doesn't use those words never shows in the filter. This writes the seller's chosen
 * accessibility items as plain words people search for, plus the seller's own accessibility details.
 */
final class AccessibilityText
{
    /** The words for each item, as buyers search for them. */
    private const WORDS = [
        'step_free_entry' => 'step-free entry',
        'lift' => 'lift (elevator) access',
        'bathroom_rails' => 'grab rails in the bathroom',
        'wide_doorways' => 'wide doorways',
        'roll_in_shower' => 'a roll-in shower',
        'accessible_parking' => 'accessible parking',
        'disability_access' => 'wheelchair access',
        'accessible_bathroom' => 'an accessible bathroom',
        'lower_cabinets' => 'lower kitchen benches',
        'non_slip_floor' => 'non-slip floors',
        'ramped_access' => 'ramp access',
    ];

    /** "Accessibility: step-free entry, wide doorways and ramp access." or null when nothing is chosen. */
    public static function sentence(Listing $listing): ?string
    {
        $chosen = $listing->features ?? [];
        $words = array_values(array_filter(array_map(fn (string $code) => in_array($code, $chosen, true) ? self::WORDS[$code] : null, array_keys(self::WORDS))));
        if ($words !== [] && in_array('one_storey', $chosen, true)) {
            array_unshift($words, 'single storey');
        }
        $details = trim((string) $listing->accessibility_details);
        if ($words === [] && $details === '') {
            return null;
        }
        $line = $words === [] ? '' : 'Accessibility: '.self::join($words).'.';

        return trim($line.($details !== '' ? ($line !== '' ? ' ' : 'Accessibility: ').rtrim($details, '.').'.' : ''));
    }

    /** The description for portals: the seller's text, then the accessibility sentence when there is one. */
    public static function withDescription(Listing $listing, ?string $description = null): string
    {
        $text = rtrim((string) ($description ?? $listing->description));
        $sentence = self::sentence($listing);
        if ($sentence === null || str_contains($text, $sentence)) {
            return $text;
        }

        return ($text !== '' ? $text."\n\n" : '').$sentence;
    }

    /** @param  list<string>  $words */
    private static function join(array $words): string
    {
        if (count($words) === 1) {
            return $words[0];
        }
        $last = array_pop($words);

        return implode(', ', $words).' and '.$last;
    }
}
