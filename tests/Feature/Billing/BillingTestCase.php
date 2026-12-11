<?php

namespace Tests\Feature\Billing;

use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Stripe\WebhookSignature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

abstract class BillingTestCase extends TestCase
{
    use RefreshDatabase;

    protected const SECRET = 'whsec_test';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config([
            'inertia.ssr.enabled' => false,
            'services.stripe.secret' => 'sk_test_123',
            'services.stripe.webhook_secrets' => [self::SECRET],
            'soldly.legal.entity_name' => 'SoldSolo Pty Ltd',
            'soldly.legal.abn' => '12 345 678 901',
            'soldly.legal.gst_registered' => true,
        ]);
    }

    /**
     * @param  list<array{0: string, 1: int, 2?: bool}>  $items
     * @param  array<string, mixed>  $attributes
     */
    protected function order(array $items = [['Plus package', 129500]], array $attributes = [], ?Agency $agency = null): Order
    {
        $email = User::query()->where('email', 'kate@example.test')->exists() ? fake()->unique()->safeEmail() : 'kate@example.test';
        $user = User::factory()->create(['name' => 'Kate Seller', 'email' => $email]);
        $total = array_sum(array_column($items, 1)) - (int) ($attributes['discount_cents'] ?? 0);

        $order = Order::query()->create([
            'kind' => OrderKind::SellerPackage,
            'agency_id' => $agency?->id,
            'user_id' => $user->id,
            'buyer_name' => $user->name,
            'buyer_email' => $user->email,
            'subtotal_cents' => array_sum(array_column($items, 1)),
            'total_cents' => $total,
            'gst_cents' => (int) round($total / 11),
            ...$attributes,
        ]);

        foreach ($items as $item) {
            $order->items()->create([
                'description' => $item[0],
                'unit_price_cents' => $item[1],
                'total_cents' => $item[1],
                'is_addon' => $item[2] ?? false,
            ]);
        }

        return $order;
    }

    /**
     * @param  array<string, mixed>  $object
     */
    protected function webhook(string $type, array $object, string $id = 'evt_1', ?string $account = null): TestResponse
    {
        $payload = json_encode(array_filter([
            'id' => $id,
            'type' => $type,
            'account' => $account,
            'data' => ['object' => $object],
        ], fn ($v) => $v !== null), JSON_THROW_ON_ERROR);

        return $this->call('POST', 'http://localhost/webhooks/stripe', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => WebhookSignature::sign($payload, self::SECRET),
            'CONTENT_TYPE' => 'application/json',
        ], $payload);
    }
}
