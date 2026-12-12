<?php

namespace App\Domain\Integrations\Tests;

use App\Domain\Demo\Demo;
use App\Models\User;
use Illuminate\Support\Facades\Http;

/** Sends Cloudflare a dummy token: a good secret answers "invalid response", a bad one "invalid secret". */
class TurnstileTest implements IntegrationTest
{
    public function run(array $input, User $by): array
    {
        if (! filled(config('services.turnstile.secret_key')) || ! filled(config('services.turnstile.site_key'))) {
            return ['ok' => false, 'message' => 'Add the site key and secret key first, and save.'];
        }
        if (Demo::enabled() && ! Demo::mayReach('POST', 'challenges.cloudflare.com')) {
            return ['ok' => true, 'message' => 'Demo mode: Cloudflare is not contacted, so the secret was not checked.'];
        }
        $response = Http::asForm()->timeout(10)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
            'secret' => (string) config('services.turnstile.secret_key'), 'response' => 'soldsolo-connection-test',
        ]);
        $codes = (array) $response->json('error-codes', []);
        if (in_array('invalid-input-secret', $codes, true)) {
            return ['ok' => false, 'message' => 'Cloudflare did not accept the secret key.'];
        }

        return $response->successful()
            ? ['ok' => true, 'message' => 'Cloudflare accepted the secret key. Forms now check for bots.']
            : ['ok' => false, 'message' => 'Cloudflare could not be reached ('.$response->status().').'];
    }
}
