<?php

namespace Tests\Feature\Cells;

use App\Domain\Api\ApiClients;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Cells\Cell;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Messaging\TwilioClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Sprint 49.2: ids that leave a cell carry it; the home cell's ids stay exactly as they were. */
class CellIdsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_home_cell_tags_nothing(): void
    {
        config(['cell.id' => null]);
        $this->assertNull(Cell::tag());
        $this->assertSame('1', Cell::id());
        $this->assertSame('', Cell::prefix());
        $params = ['mode' => 'payment', 'metadata' => ['order_id' => '5']];
        $this->assertSame($params, Cell::tagStripe('checkout/sessions', $params));
        $this->assertSame('https://x.test/cb', Cell::tagUrl('https://x.test/cb'));

        config(['cell.id' => '1']);
        $this->assertNull(Cell::tag(), 'CELL_ID=1 is the home cell too.');

        config(['cell.id' => 'two']);
        $this->assertNull(Cell::tag(), 'A cell id that is not a number is ignored.');
    }

    public function test_stripe_objects_made_in_a_cell_carry_it(): void
    {
        config(['cell.id' => '2']);
        $payment = Cell::tagStripe('checkout/sessions', ['mode' => 'payment', 'metadata' => ['order_id' => '5']]);
        $this->assertSame(['order_id' => '5', 'cell' => '2'], $payment['metadata']);
        $this->assertSame(['cell' => '2'], $payment['payment_intent_data']['metadata']);

        $subscription = Cell::tagStripe('/checkout/sessions', ['mode' => 'subscription', 'subscription_data' => ['metadata' => ['agency_id' => '9']]]);
        $this->assertSame(['agency_id' => '9', 'cell' => '2'], $subscription['subscription_data']['metadata']);
        $this->assertSame(['cell' => '2'], $subscription['metadata']);
        $this->assertArrayNotHasKey('payment_intent_data', $subscription);

        $this->assertSame(['metadata' => ['plan' => 'pro', 'cell' => '2']], Cell::tagStripe('products', ['metadata' => ['plan' => 'pro']]));
        $this->assertSame(['email' => 'a@b.test'], Cell::tagStripe('customers', ['email' => 'a@b.test']), 'Calls without metadata are left alone.');

        config(['services.stripe.secret' => 'sk_test_x']);
        Http::fake(['api.stripe.com/*' => Http::response(['id' => 'cs_1'])]);
        app(StripeClient::class)->post('/v1/checkout/sessions', ['mode' => 'payment']);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/v1/checkout/sessions') && $r['metadata']['cell'] === '2' && $r['payment_intent_data']['metadata']['cell'] === '2');
    }

    public function test_api_credentials_reply_addresses_and_callbacks_carry_the_cell(): void
    {
        config(['cell.id' => '3', 'inbox.inbound_domain' => 'in.soldly.test']);

        $client = app(ApiClients::class)->create(null, 'Partner', ['listings:read'], null);
        $this->assertStringStartsWith('cl_c3_', $client['client']->client_id);
        $this->assertStringStartsWith('sk_c3_', $client['secret']);
        $this->assertSame('3', Cell::of($client['client']->client_id));
        $this->assertSame('3', Cell::of($client['secret']));

        $token = app(ApiClients::class)->issueToken($client['client']->client_id, $client['secret'], 'listings:read');
        $this->assertNotNull($token);
        $this->assertStringStartsWith('c3.', $token['access_token']);
        $this->assertSame('3', Cell::of($token['access_token']));

        $conversation = new Conversation(['reply_token' => str_repeat('a', 24)]);
        $conversation->reply_token = str_repeat('a', 24);
        $address = (string) $conversation->replyAddress();
        $this->assertSame('c-'.str_repeat('a', 24).'+c3@in.soldly.test', $address);
        $this->assertSame('3', Cell::of($address));

        $this->assertSame('https://x.test/cb?cell=3', Cell::tagUrl('https://x.test/cb'));
        $this->assertSame('https://x.test/cb?a=1&cell=3', Cell::tagUrl('https://x.test/cb?a=1'));

        config(['messaging.twilio.account_sid' => 'AC1', 'messaging.twilio.auth_token' => 't', 'messaging.twilio.from' => '+61400000000']);
        Http::fake(['*' => Http::response(['sid' => 'SM1'])]);
        try {
            app(TwilioClient::class)->send(['To' => '+61400000001', 'From' => '+61400000000', 'Body' => 'Hi']);
        } catch (\Throwable) {
            // Only the request matters here.
        }
        Http::assertSent(fn (Request $r) => str_ends_with((string) ($r['StatusCallback'] ?? ''), '/webhooks/twilio/status?cell=3'));
    }

    public function test_ids_without_a_cell_belong_to_the_home_cell(): void
    {
        foreach (['cl_abc', 'sk_abcdef', str_repeat('x', 64), 'c-'.str_repeat('a', 24).'@in.test', null, ['cell' => 'x'], []] as $ref) {
            $this->assertSame('1', Cell::of($ref));
        }
        $this->assertSame('12', Cell::of(['cell' => '12']));
    }

    public function test_health_reports_the_cell(): void
    {
        config(['cell.id' => '4']);
        $this->getJson(route('health'))->assertJsonPath('cell', '4');
    }
}
