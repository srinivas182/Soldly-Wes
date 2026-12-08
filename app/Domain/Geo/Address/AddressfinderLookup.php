<?php

namespace App\Domain\Geo\Address;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Street addresses from Addressfinder (Australian, paid per lookup). Drop-in fallback for G-NAF.
 * Suggestions are cached briefly so a chosen address can be found again without a second call.
 */
class AddressfinderLookup implements AddressLookup
{
    public function __construct(private readonly SuburbMatcher $suburbs) {}

    public function suggest(string $query, int $limit = 8): array
    {
        if (mb_strlen(trim($query)) < 3) {
            return [];
        }

        $response = Http::timeout(5)->acceptJson()->get((string) config('valuation.address.addressfinder.url'), [
            'key' => config('valuation.address.addressfinder.key'),
            'secret' => config('valuation.address.addressfinder.secret'),
            'q' => $query,
            'format' => 'json',
            'source' => 'gnaf',
            'max' => $limit,
        ]);
        $response->throw();

        $completions = $response->json('completions');
        $suggestions = [];

        foreach (is_array($completions) ? $completions : [] as $item) {
            // Autocomplete items carry the full address in "a" and the address id in "id".
            $full = is_array($item) ? ($item['a'] ?? $item['full_address'] ?? null) : null;
            if (! is_array($item) || ! is_string($full) || ! is_string($item['id'] ?? null)) {
                continue;
            }
            $suggestion = $this->parse($full, $item['id']);
            if ($suggestion !== null) {
                Cache::put($this->cacheKey($suggestion->ref), $suggestion->label, now()->addHour());
                $suggestions[] = $suggestion;
            }
        }

        return $suggestions;
    }

    public function find(string $ref): ?AddressSuggestion
    {
        if (! str_starts_with($ref, 'af:')) {
            return null;
        }

        $label = Cache::get($this->cacheKey($ref));

        return is_string($label) ? $this->parse($label, substr($ref, 3)) : null;
    }

    public function name(): string
    {
        return 'addressfinder';
    }

    /** "7 Elm Court, SEAVIEW VIC 3999" into its parts. */
    private function parse(string $full, string $id): ?AddressSuggestion
    {
        if (preg_match('/^(.+),\s*(.+?)\s+(NSW|VIC|QLD|WA|SA|TAS|ACT|NT)\s+(\d{4})$/i', trim($full), $m) !== 1) {
            return null;
        }

        $suburb = Str::title(Str::lower($m[2]));
        $state = Str::upper($m[3]);

        return new AddressSuggestion(
            label: "{$m[1]}, {$suburb} {$state} {$m[4]}",
            ref: 'af:'.$id,
            streetAddress: $m[1],
            suburb: $suburb,
            state: $state,
            postcode: $m[4],
            suburbId: $this->suburbs->match($suburb, $state, $m[4]),
        );
    }

    private function cacheKey(string $ref): string
    {
        return 'addressfinder:'.sha1($ref);
    }
}
