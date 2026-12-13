<?php

namespace App\Domain\Integrations\Tests;

use App\Domain\Geo\Address\AddressLookup;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\Http;

/** Looks up a well-known address with the lookup chosen now. */
class AddressTest implements IntegrationTest
{
    public function run(array $input, User $by): array
    {
        if (config('valuation.address.driver') === 'addressfinder') {
            $response = Http::timeout(10)->acceptJson()->get((string) config('valuation.address.addressfinder.url'), [
                'key' => (string) config('valuation.address.addressfinder.key'), 'secret' => (string) config('valuation.address.addressfinder.secret'),
                'q' => '1 George Street Sydney', 'format' => 'json', 'source' => 'gnaf,paf', 'max' => 3,
            ]);
            if (! $response->successful() || ! is_array($response->json('completions'))) {
                return ['ok' => false, 'message' => 'Addressfinder did not accept the key and secret ('.$response->status().').'];
            }
            $first = (string) ($response->json('completions.0.full_address') ?? '');

            return ['ok' => true, 'message' => 'Addressfinder is connected. "1 George Street Sydney" found: '.($first !== '' ? $first : 'no match').'.'];
        }
        $suggestions = app(AddressLookup::class)->suggest('Seaview', 3);

        return ['ok' => true, 'message' => Brand::name().'\'s suburb lookup is working ('.count($suggestions).' suggestions for "Seaview"). No keys are needed.'];
    }
}
