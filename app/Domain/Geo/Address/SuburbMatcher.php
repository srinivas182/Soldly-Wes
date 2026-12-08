<?php

namespace App\Domain\Geo\Address;

use App\Domain\Geo\Models\Suburb;
use Illuminate\Support\Str;

/**
 * Links an address from an outside provider to our suburbs table by name, state and postcode.
 */
class SuburbMatcher
{
    public function match(string $suburb, string $state, string $postcode): ?int
    {
        $id = Suburb::query()
            ->whereRaw('LOWER(name) = ?', [Str::lower(trim($suburb))])
            ->where('state', Str::upper(trim($state)))
            ->where('postcode', trim($postcode))
            ->value('id');

        return is_numeric($id) ? (int) $id : null;
    }
}
