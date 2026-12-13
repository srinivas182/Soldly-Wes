<?php

namespace App\Domain\Integrations\Tests;

use App\Domain\Demo\Demo;
use App\Domain\Listing\Media\SpacesMediaStore;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Str;
use Throwable;

/** Writes, reads back and deletes a small file in the bucket. */
class SpacesTest implements IntegrationTest
{
    public function run(array $input, User $by): array
    {
        if (config('listing.store') !== 'spaces') {
            return ['ok' => true, 'message' => 'Files are stored on the droplet. Choose Spaces and save to test a bucket.'];
        }
        if (Demo::enabled() && ! filled(config('listing.spaces.endpoint'))) {
            return ['ok' => true, 'message' => 'Demo mode: the bucket is not contacted unless SPACES_ENDPOINT is set, so it was not checked.'];
        }
        $store = new SpacesMediaStore((string) config('listing.spaces.bucket'), (string) config('listing.spaces.region'), (string) config('listing.spaces.key'),
            (string) config('listing.spaces.secret'), (string) config('listing.spaces.endpoint'));
        $path = 'connection-tests/'.Str::lower(Str::random(12)).'.txt';
        try {
            $store->put($path, Brand::name().' connection test', 'text/plain');
            $back = $store->get($path);
            $store->delete($path);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'The bucket did not accept a test file: '.mb_substr($e->getMessage(), 0, 160)];
        }

        return $back === Brand::name().' connection test'
            ? ['ok' => true, 'message' => 'Wrote, read back and deleted a test file in '.config('listing.spaces.bucket').'.']
            : ['ok' => false, 'message' => 'The test file was written but could not be read back. Check the key can read the bucket.'];
    }
}
