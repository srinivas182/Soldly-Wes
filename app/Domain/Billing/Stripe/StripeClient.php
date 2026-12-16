<?php

namespace App\Domain\Billing\Stripe;

use App\Domain\Cells\Cell;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Talks to Stripe's REST API directly (form-encoded requests, JSON responses), so no SDK is
 * needed. Calls for an agency's own Stripe account pass its account id (Stripe Connect).
 */
class StripeClient
{
    private const BASE = 'https://api.stripe.com';

    public function configured(): bool
    {
        return filled(config('services.stripe.secret'));
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function post(string $path, array $params = [], ?string $account = null, ?string $idempotencyKey = null): array
    {
        // Objects carry the cell that made them, so their webhooks can be routed (Sprint 49.2).
        return $this->send('post', $path, Cell::tagStripe($path, $params), $account, $idempotencyKey);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function get(string $path, array $params = [], ?string $account = null): array
    {
        return $this->send('get', $path, $params, $account);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function delete(string $path, array $params = [], ?string $account = null): array
    {
        return $this->send('delete', $path, $params, $account);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $params, ?string $account, ?string $idempotencyKey = null): array
    {
        if (! $this->configured()) {
            throw new RuntimeException('Stripe is not configured (STRIPE_SECRET).');
        }

        $request = $this->request($account, $idempotencyKey);
        $url = self::BASE.$path;

        $response = match ($method) {
            'get' => $request->get($url, $params),
            'delete' => $request->delete($url, $params),
            default => $request->asForm()->post($url, $params),
        };

        if ($response->failed()) {
            $message = $response->json('error.message');
            throw new StripeException(is_string($message) ? $message : 'Stripe request failed', $response->status(), $response->json('error.code'));
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    private function request(?string $account, ?string $idempotencyKey): PendingRequest
    {
        // The API version is the one set on SoldSolo's Stripe account (pinned in the dashboard).
        $headers = [];
        if ($account !== null) {
            $headers['Stripe-Account'] = $account;
        }
        if ($idempotencyKey !== null) {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        return Http::withBasicAuth((string) config('services.stripe.secret'), '')
            ->withHeaders($headers)
            ->acceptJson()
            ->timeout(15)
            ->retry(2, 300, throw: false);
    }
}
