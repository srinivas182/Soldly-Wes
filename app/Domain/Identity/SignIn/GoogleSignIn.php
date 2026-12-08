<?php

namespace App\Domain\Identity\SignIn;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * "Continue with Google" using OpenID Connect directly (authorisation code flow).
 *
 * Google needs a fixed callback address, so every site sends people to Google with the
 * platform domain's callback; the state remembers which storefront they started on, and
 * GoogleController hands them back there with a single-use token.
 */
class GoogleSignIn
{
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const USERINFO_URL = 'https://openidconnect.googleapis.com/v1/userinfo';

    public function configured(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    /**
     * @param  array{return_to: string, estimate: string|null, marketing: bool}  $context
     */
    public function redirectUrl(array $context): string
    {
        $state = Str::random(40);
        Cache::put($this->stateKey($state), $context, now()->addMinutes(10));

        return self::AUTH_URL.'?'.http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => $this->callbackUrl(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'prompt' => 'select_account',
        ]);
    }

    /**
     * The context saved with the state, once. Null for an unknown or reused state.
     *
     * @return array{return_to: string, estimate: string|null, marketing: bool}|null
     */
    public function pullState(string $state): ?array
    {
        if ($state === '' || strlen($state) !== 40) {
            return null;
        }

        /** @var array{return_to: string, estimate: string|null, marketing: bool}|null */
        return Cache::pull($this->stateKey($state));
    }

    /**
     * Exchanges the code and returns the verified Google account, or null.
     *
     * @return array{sub: string, email: string, name: string}|null
     */
    public function user(string $code): ?array
    {
        $token = Http::asForm()->timeout(8)->post(self::TOKEN_URL, [
            'code' => $code,
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'redirect_uri' => $this->callbackUrl(),
            'grant_type' => 'authorization_code',
        ]);

        $accessToken = $token->json('access_token');
        if (! $token->ok() || ! is_string($accessToken)) {
            return null;
        }

        $info = Http::withToken($accessToken)->timeout(8)->get(self::USERINFO_URL);
        $sub = $info->json('sub');
        $email = $info->json('email');

        if (! $info->ok() || ! is_string($sub) || ! is_string($email) || $info->json('email_verified') !== true) {
            return null;
        }

        $name = $info->json('name');

        return ['sub' => $sub, 'email' => Str::lower($email), 'name' => is_string($name) && $name !== '' ? $name : Str::before($email, '@')];
    }

    public function callbackUrl(): string
    {
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';

        return $scheme.'://'.config('soldly.domains.platform').'/auth/google/callback';
    }

    private function stateKey(string $state): string
    {
        return 'google-signin:'.$state;
    }
}
