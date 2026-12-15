<?php

namespace App\Domain\Integrations\Tests;

use App\Domain\Academy\Video\HeyGen;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Lists the presenters on the HeyGen account (Sprint 42.4). Costs nothing. */
class HeyGenTest implements IntegrationTest
{
    public function run(array $input, User $by): array
    {
        $heygen = app(HeyGen::class);
        if (! $heygen->available()) {
            return ['ok' => false, 'message' => 'Enter the HeyGen API key and save first.'];
        }
        Cache::forget('heygen:avatars:'.md5((string) config('academy.heygen.key')));
        try {
            $count = count($heygen->avatars());
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'HeyGen refused the key: '.mb_substr($e->getMessage(), 0, 160)];
        }

        return ['ok' => true, 'message' => "Connected to HeyGen. {$count} presenters available. Choose one in Admin › Academy › Presenter."];
    }
}
