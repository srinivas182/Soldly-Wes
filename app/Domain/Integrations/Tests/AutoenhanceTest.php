<?php

namespace App\Domain\Integrations\Tests;

use App\Domain\Listing\Media\Enhance\Autoenhance;
use App\Models\User;
use Throwable;

/** Checks the Autoenhance key (Sprint 44.1). Costs nothing: no photo is enhanced. */
class AutoenhanceTest implements IntegrationTest
{
    public function run(array $input, User $by): array
    {
        $api = app(Autoenhance::class);
        if (! $api->available()) {
            return ['ok' => false, 'message' => 'Enter the Autoenhance API key and save first.'];
        }
        try {
            $ok = $api->keyWorks();
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'Autoenhance did not answer: '.mb_substr($e->getMessage(), 0, 160)];
        }

        return $ok ? ['ok' => true, 'message' => 'Connected to Autoenhance. Agents and sellers can now enhance photos in the Listing Studio.']
            : ['ok' => false, 'message' => 'Autoenhance refused the key. Check it was copied in full.'];
    }
}
