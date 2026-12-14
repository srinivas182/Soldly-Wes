<?php

namespace App\Domain\Agency\Move\Import;

use App\Domain\Listing\Models\Listing;

/**
 * Links an imported open home or enquiry to a listing only when the address, written either way
 * ("3/7 Beach Rd, Torquay VIC 3228" or "Unit 3, 7 Beach Road Torquay"), is the same as exactly one
 * of the agency's listings. Otherwise it stays on the contact's timeline with the address as
 * written, never linked to a guess (Sprint 34.3).
 */
final class HomeMatcher
{
    private const WORDS = ['st' => 'street', 'rd' => 'road', 'ave' => 'avenue', 'av' => 'avenue', 'dr' => 'drive', 'ct' => 'court', 'cres' => 'crescent', 'cr' => 'crescent',
        'pl' => 'place', 'pde' => 'parade', 'tce' => 'terrace', 'ln' => 'lane', 'hwy' => 'highway', 'blvd' => 'boulevard', 'bvd' => 'boulevard', 'cl' => 'close',
        'cct' => 'circuit', 'gr' => 'grove', 'gv' => 'grove', 'esp' => 'esplanade', 'sq' => 'square', 'gdns' => 'gardens', 'mt' => 'mount', 'nth' => 'north', 'sth' => 'south'];

    /** @var array<string, list<int>> address key → listing ids */
    private array $keys = [];

    public static function key(string $address): string
    {
        $a = mb_strtolower(trim($address));
        $a = preg_replace('/\s+(nsw|vic|qld|wa|sa|tas|act|nt)\.?(\s+\d{4})?\s*$/', '', $a) ?? $a;
        $a = preg_replace('/\s+\d{4}\s*$/', '', $a) ?? $a;
        $a = preg_replace('/\b(unit|apartment|apt|flat|villa|townhouse|u)\s*(\w+)\s*[,\/]?\s*(?=\d)/', '$2/', $a) ?? $a; // "Unit 3, 7 Beach Rd" → "3/7 Beach Rd"
        $a = preg_replace('/\s*\/\s*/', '/', $a) ?? $a;
        $a = preg_replace('/[^\p{L}\p{N}\/\- ]+/u', ' ', $a) ?? $a;
        $words = array_map(fn (string $w) => self::WORDS[$w] ?? $w, array_values(array_filter(explode(' ', $a), fn ($w) => $w !== '')));

        return implode(' ', $words);
    }

    public function __construct(int $agencyId)
    {
        $listings = Listing::acrossAgencies()->where('agency_id', $agencyId)->get(['id', 'unit_number', 'street_number', 'street_name', 'suburb_name']);
        foreach ($listings as $listing) {
            $street = trim(($listing->unit_number !== null && $listing->unit_number !== '' ? $listing->unit_number.'/' : '').$listing->street_number.' '.$listing->street_name);
            $this->keys[self::key($street.' '.$listing->suburb_name)][] = $listing->id;
        }
    }

    /** Add homes that will exist once this import's listings are in (for the preview). */
    public function expect(string $address): void
    {
        $this->keys[self::key($address)][] = 0;
    }

    /** The one listing at this address, 0 for one still to come in, or null. */
    public function find(?string $address): ?int
    {
        if ($address === null || $address === '') {
            return null;
        }
        $ids = array_values(array_unique($this->keys[self::key($address)] ?? []));

        return count($ids) === 1 ? $ids[0] : null;
    }
}
