<?php

namespace App\Domain\Integrations\Tests;

use App\Domain\Voice\Providers\PhoneProviders;
use App\Models\User;

/**
 * Sprint 73.1: checks each provider that has keys (Twilio and Plivo): the account, the shared number, and where its
 * calls and texts go. Says which provider is on for new private numbers.
 */
class PrivateNumbersTest implements IntegrationTest
{
    public function __construct(private readonly PhoneProviders $providers) {}

    public function run(array $input, User $by): array
    {
        $on = $this->providers->current();
        $lines = [];
        $ok = true;
        foreach (PhoneProviders::KEYS as $key) {
            $provider = $this->providers->get($key);
            if (! $provider->configured() && $key !== $on->key()) {
                continue;
            }
            if ($key === 'twilio' && str_starts_with((string) config('messaging.twilio.account_sid'), 'ACdemo')) {
                $lines[] = 'Twilio: the demo\'s placeholder account. Add real keys under Text messages to test it.';
                $ok = $ok && $key !== $on->key();

                continue;
            }
            $checks = $provider->check();
            $failed = array_values(array_filter($checks, fn (array $c) => ! $c['ok']));
            $lines[] = $provider->name().($key === $on->key() ? ' (on)' : '').': '
                .($failed === [] ? 'all '.count($checks).' checks passed.' : implode(' ', array_map(fn (array $c) => $c['label'].': '.$c['detail'].'.', $failed)));
            if ($key === $on->key() && $failed !== []) {
                $ok = false;
            }
        }

        return ['ok' => $ok, 'message' => 'New private numbers use '.$on->name().'. '.implode(' ', $lines)];
    }
}
