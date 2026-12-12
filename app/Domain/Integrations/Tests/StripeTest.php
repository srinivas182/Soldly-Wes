<?php

namespace App\Domain\Integrations\Tests;

use App\Domain\Demo\Demo;
use App\Models\User;
use Illuminate\Support\Facades\Http;

/** Reads the Stripe account with the secret key, and says whether it is test or live. */
class StripeTest implements IntegrationTest
{
    public function run(array $input, User $by): array
    {
        $secret = (string) config('services.stripe.secret');
        if ($secret === '') {
            return ['ok' => false, 'message' => 'Add the secret key first, and save.'];
        }
        if (Demo::enabled() && ! str_starts_with($secret, 'sk_test_')) {
            return ['ok' => true, 'message' => 'Demo mode: only test keys (sk_test_…) reach Stripe, so this key was not checked.'];
        }
        $account = Http::timeout(15)->withToken($secret)->acceptJson()->get('https://api.stripe.com/v1/account');
        if (! $account->successful()) {
            return ['ok' => false, 'message' => 'Stripe did not accept the secret key ('.$account->status().'): '.mb_substr((string) $account->json('error.message', ''), 0, 160)];
        }
        $mode = str_starts_with($secret, 'sk_live_') || str_starts_with($secret, 'rk_live_') ? 'live' : 'test';
        $name = (string) ($account->json('settings.dashboard.display_name') ?? $account->json('business_profile.name') ?? $account->json('id'));
        $hooks = count((array) config('services.stripe.webhook_secrets'));

        return ['ok' => $hooks > 0, 'message' => "Connected to {$name} in {$mode} mode.".($hooks > 0 ? " {$hooks} webhook secret(s) set." : ' Add the webhook signing secret, or payments will not be confirmed.')];
    }
}
