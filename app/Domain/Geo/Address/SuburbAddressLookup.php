<?php

namespace App\Domain\Geo\Address;

use App\Domain\Geo\Models\Suburb;
use App\Domain\Geo\SuburbSearch;

/**
 * Suburbs only, from our own suburbs table. Used locally and as the fallback when the street
 * address provider is unavailable: people can still get a suburb-level answer.
 */
class SuburbAddressLookup implements AddressLookup
{
    public function __construct(private readonly SuburbSearch $search) {}

    public function suggest(string $query, int $limit = 8): array
    {
        // "14 Gull Street, Seaview": keep the street as typed and match the suburb (Sprint 26.1).
        // Without this, a street address found nothing and the listing had no street.
        [$street, $place] = self::split($query);
        if ($street !== null) {
            return array_values($this->search->search($place, $limit)->map(fn (Suburb $s) => $this->toSuggestion($s, $street))->all());
        }

        return array_values($this->search->search($query, $limit)->map(fn (Suburb $s) => $this->toSuggestion($s))->all());
    }

    public function find(string $ref): ?AddressSuggestion
    {
        if (preg_match('/^street:(\d+):([A-Za-z0-9_-]+)$/', $ref, $m) === 1) {
            $street = self::cleanStreet((string) base64_decode(strtr($m[2], '-_', '+/'), true));
            $suburb = $street !== null ? Suburb::query()->find((int) $m[1]) : null;

            return $suburb !== null ? $this->toSuggestion($suburb, $street) : null;
        }
        if (preg_match('/^suburb:(\d+)$/', $ref, $m) !== 1) {
            return null;
        }

        $suburb = Suburb::query()->find((int) $m[1]);

        return $suburb !== null ? $this->toSuggestion($suburb) : null;
    }

    /**
     * Splits "14 Gull Street, Seaview" (or "2/14 Gull St Seaview") into the street and the place
     * to search for. A query with no street number is a suburb search.
     *
     * @return array{0: string|null, 1: string}
     */
    public static function split(string $query): array
    {
        $query = trim(preg_replace('/\s+/', ' ', $query) ?? '');
        if (preg_match('/^(\d+[A-Za-z]?\/)?\d+[A-Za-z]?\s+\S/', $query) !== 1) {
            return [null, $query];
        }
        if (str_contains($query, ',')) {
            $place = trim((string) substr($query, (int) strrpos($query, ',') + 1));
            $street = self::cleanStreet(substr($query, 0, (int) strrpos($query, ',')));

            return $street !== null && $place !== '' ? [$street, $place] : [null, $query];
        }
        // No comma: the words after a street type (Street, St, Road...) are the suburb.
        if (preg_match('/^(.+?\b(?:street|st|road|rd|avenue|ave|drive|dr|court|ct|crescent|cres|place|pl|lane|ln|parade|pde|close|cl|way|terrace|tce|boulevard|bvd|highway|hwy|circuit|cct|grove|gr|esplanade|esp))\s+(.+)$/i', $query, $m) === 1) {
            $street = self::cleanStreet($m[1]);

            return $street !== null ? [$street, $m[2]] : [null, $query];
        }

        return [null, $query];
    }

    private static function cleanStreet(string $street): ?string
    {
        $street = trim(preg_replace('/\s+/', ' ', $street) ?? '');

        return preg_match('/^(\d+[A-Za-z]?\/)?\d+[A-Za-z]?\s+[\pL][\pL\pN\'\.\- ]{1,80}$/u', $street) === 1 ? ucwords(strtolower($street)) : null;
    }

    public function name(): string
    {
        return 'suburbs';
    }

    private function toSuggestion(Suburb $suburb, ?string $street = null): AddressSuggestion
    {
        return new AddressSuggestion(
            label: $street !== null ? $street.', '.$suburb->label() : $suburb->label(),
            ref: $street !== null ? 'street:'.$suburb->id.':'.rtrim(strtr(base64_encode($street), '+/', '-_'), '=') : 'suburb:'.$suburb->id,
            streetAddress: $street,
            suburb: $suburb->name,
            state: $suburb->state,
            postcode: $suburb->postcode,
            latitude: $suburb->latitude !== null ? (float) $suburb->latitude : null,
            longitude: $suburb->longitude !== null ? (float) $suburb->longitude : null,
            suburbId: $suburb->id,
        );
    }
}
