<?php

namespace App\Http\Controllers;

use App\Domain\Billing\Jobs\ProcessStripeEvent;
use App\Domain\Billing\Models\StripeEvent;
use App\Domain\Billing\Stripe\WebhookSignature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Receives Stripe webhooks (platform and connected accounts): checks the signature, stores the
 * event once, and hands it to a queued job. Stripe gets a quick 200 so it does not retry.
 */
class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, WebhookSignature $signature): JsonResponse
    {
        $payload = $request->getContent();
        /** @var list<string> $secrets */
        $secrets = (array) config('services.stripe.webhook_secrets');

        if (! $signature->valid($payload, $request->header('Stripe-Signature'), $secrets)) {
            return response()->json(['error' => 'Invalid signature'], 400);
        }

        $data = json_decode($payload, true);
        if (! is_array($data) || ! is_string($data['id'] ?? null) || ! is_string($data['type'] ?? null)) {
            return response()->json(['error' => 'Invalid event'], 400);
        }

        $event = StripeEvent::query()->firstOrCreate(['stripe_id' => $data['id']], [
            'type' => $data['type'],
            'account' => is_string($data['account'] ?? null) ? $data['account'] : null,
            'payload' => $data,
        ]);

        if ($event->wasRecentlyCreated) {
            ProcessStripeEvent::dispatch($event->id)->afterCommit();
        }

        return response()->json(['received' => true]);
    }
}
