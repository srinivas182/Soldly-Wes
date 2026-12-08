<?php

namespace App\Domain\Geo;

use App\Domain\Geo\Models\Suburb;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Finds suburbs by name or postcode. Exact names come first, then names starting with the
 * text, then names containing it. A four-digit query is treated as a postcode, and a trailing
 * state ("seaview vic") narrows the results.
 */
class SuburbSearch
{
    private const STATES = ['NSW', 'VIC', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'];

    /**
     * @return Collection<int, Suburb>
     */
    public function search(string $query, int $limit = 8): Collection
    {
        $query = Str::of($query)->squish()->replace(',', ' ')->squish()->toString();

        if (mb_strlen($query) < 2) {
            return new Collection;
        }

        if (preg_match('/^\d{4}$/', $query) === 1) {
            return Suburb::query()->where('postcode', $query)->orderBy('name')->limit($limit)->get();
        }

        $state = null;
        $postcode = null;
        $words = explode(' ', $query);
        while (count($words) > 1) {
            $last = Str::upper((string) end($words));
            if (in_array($last, self::STATES, true) && $state === null) {
                $state = $last;
            } elseif (preg_match('/^\d{4}$/', $last) === 1 && $postcode === null) {
                $postcode = $last;
            } else {
                break;
            }
            array_pop($words);
        }

        $name = Str::lower(implode(' ', $words));
        $like = str_replace(['%', '_'], ['\%', '\_'], $name);

        return Suburb::query()
            ->whereRaw('LOWER(name) LIKE ?', ["%{$like}%"])
            ->when($state !== null, fn ($q) => $q->where('state', $state))
            ->when($postcode !== null, fn ($q) => $q->where('postcode', $postcode))
            ->orderByRaw('CASE WHEN LOWER(name) = ? THEN 0 WHEN LOWER(name) LIKE ? THEN 1 ELSE 2 END', [$name, "{$like}%"])
            ->orderByRaw('LENGTH(name)')
            ->orderBy('name')
            ->orderBy('state')
            ->limit($limit)
            ->get();
    }
}
