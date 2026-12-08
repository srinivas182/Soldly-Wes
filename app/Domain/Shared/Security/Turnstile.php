<?php

namespace App\Domain\Shared\Security;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cloudflare Turnstile bot check for public forms.
 *
 * When no secret is configured (local development and tests) the check is skipped. Production
 * must set TURNSTILE_SECRET_KEY; the health check reports it when missing.
 */
class Turnstile
{
    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function enabled(): bool
    {
        return $this->secret() !== '';
    }

    public function siteKey(): ?string
    {
        $key = config('services.turnstile.site_key');

        return is_string($key) && $key !== '' && $this->enabled() ? $key : null;
    }

    public function verify(?string $token, ?string $ip = null): bool
    {
        if (! $this->enabled()) {
            return true;
        }

        if ($token === null || $token === '') {
            return false;
        }

        try {
            $response = Http::asForm()->timeout(5)->post(self::VERIFY_URL, array_filter([
                'secret' => $this->secret(),
                'response' => $token,
                'remoteip' => $ip,
            ]));

            return $response->ok() && $response->json('success') === true;
        } catch (Throwable $e) {
            Log::warning('Turnstile verification failed to run', ['error' => $e->getMessage()]);

            return false;
        }
    }

    private function secret(): string
    {
        $secret = config('services.turnstile.secret_key');

        return is_string($secret) ? $secret : '';
    }
}
