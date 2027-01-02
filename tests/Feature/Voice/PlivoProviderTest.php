<?php

declare(strict_types=1);

namespace Tests\Feature\Voice;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Inbox\Models\Message;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Messaging\PlivoClient;
use App\Domain\Voice\Models\ListingPhoneLine;
use App\Domain\Voice\PhoneLines;
use App\Domain\Voice\PrivateLines;
use App\Models\User;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Sprint 73.1: Plivo beside Twilio for private sellers' numbers: calls, press 1, texts, buying, releasing, signatures. */
class PlivoProviderTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'inertia.ssr.enabled' => false,
            'messaging.twilio.account_sid' => 'ACtest', 'messaging.twilio.auth_token' => 'secret', 'messaging.twilio.base_url' => 'https://api.twilio.test',
            'messaging.twilio.sms_from' => '+61400000000', 'messaging.voice.shared_number' => '+61291234567', 'messaging.voice.bundle_sid' => 'BU1',
            'messaging.voice.provider' => 'plivo',
            'messaging.plivo.auth_id' => 'MATEST', 'messaging.plivo.auth_token' => 'plivo-secret', 'messaging.plivo.base_url' => 'https://api.plivo.test',
            'messaging.plivo.app_id' => 'APP1', 'messaging.plivo.shared_number' => '+61480111222',
        ]);
        Notification::fake();
        Queue::fake();
        Http::fake(['*' => Http::response(['message_uuid' => ['pm-1'], 'api_id' => 'a'])]);
        $this->app->instance(AiClient::class, new FakeAiClient);
        $this->travelTo(Carbon::parse('2027-01-04 10:00', 'Australia/Sydney')); // Monday morning
        $this->seed(SellerPackageSeeder::class);
        $this->seller = User::factory()->create(['name' => 'Kate Seller', 'phone' => '0412 000 111', 'signed_up_as' => 'seller']);
    }

    private function listing(array $attributes = []): Listing
    {
        $package = SellerPackage::query()->whereNull('storefront_id')->where('slug', 'plus')->firstOrFail();

        return Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'street_number' => '7',
            'street_name' => 'Elm Court', 'suburb_name' => 'Seaview', 'state' => 'NSW', 'seller_package_id' => $package->id, 'privacy_consent_at' => now(), ...$attributes]);
    }

    private function line(Listing $listing, array $attributes = []): ListingPhoneLine
    {
        return ListingPhoneLine::query()->create(['listing_id' => $listing->id, 'kind' => 'dedicated', 'number' => '+61481000222', 'status' => 'active', 'provider' => 'plivo',
            'mode' => 'private', 'minutes_limit' => 60, 'texts_limit' => 100, 'period_starts_at' => now(), 'transfer_enabled' => true, 'transfer_to' => '+61412000111',
            'transfer_hours' => ['from' => '08:00', 'to' => '20:00', 'days' => [1, 2, 3, 4, 5, 6, 7]], ...$attributes]);
    }

    /** A request signed the way Plivo signs calls (V3). @param array<string, string> $params */
    private function plivo(string $path, array $params): TestResponse
    {
        $nonce = 'n'.random_int(1000, 9999);

        return $this->post($path, $params, ['X-Plivo-Signature-V3' => 'old-token-signature,'.PlivoClient::sign(url($path), $params, $nonce, 'plivo-secret'), 'X-Plivo-Signature-V3-Nonce' => $nonce]);
    }

    public function test_signatures_v3_for_calls_and_v2_for_texts_and_nothing_else_gets_in(): void
    {
        $this->line($this->listing());
        $params = ['To' => '61481000222', 'From' => '61499000333', 'CallUUID' => 'c-1'];
        $this->post('/webhooks/plivo/voice', $params)->assertForbidden();
        $this->post('/webhooks/plivo/voice', $params, ['X-Plivo-Signature-V3' => PlivoClient::sign(url('/webhooks/plivo/voice'), $params, 'n1', 'wrong'), 'X-Plivo-Signature-V3-Nonce' => 'n1'])->assertForbidden();
        $this->plivo('/webhooks/plivo/voice', $params)->assertOk();
        // A Twilio signature on the Plivo address is not enough, and the other way round.
        $this->post('/webhooks/twilio/voice', $params, ['X-Plivo-Signature-V3' => PlivoClient::sign(url('/webhooks/twilio/voice'), $params, 'n1', 'plivo-secret'), 'X-Plivo-Signature-V3-Nonce' => 'n1'])->assertForbidden();

        $text = ['To' => '61481000222', 'From' => '61499000333', 'Text' => 'Hi', 'MessageUUID' => 'm-1'];
        $this->post('/webhooks/plivo/messages', $text, ['X-Plivo-Signature-V2' => PlivoClient::signV2(url('/webhooks/plivo/messages'), 'n2', 'wrong'), 'X-Plivo-Signature-V2-Nonce' => 'n2'])->assertForbidden();
        $this->post('/webhooks/plivo/messages', $text, ['X-Plivo-Signature-V2' => PlivoClient::signV2(url('/webhooks/plivo/messages'), 'n2', 'plivo-secret'), 'X-Plivo-Signature-V2-Nonce' => 'n2'])->assertOk();
    }

    public function test_a_buyers_call_is_put_through_with_press_1_in_plivos_own_xml(): void
    {
        $line = $this->line($this->listing());

        $this->plivo('/webhooks/plivo/voice', ['To' => '61481000222', 'From' => '61499000333', 'CallUUID' => 'c-1'])->assertOk()
            ->assertSee('<Dial callerId="61481000222" timeout="20" action="'.route('webhooks.plivo.voice.after', ['line' => $line->id]).'" method="POST" redirect="true"'
                .' confirmSound="'.route('webhooks.plivo.voice.whisper', ['line' => $line->id]).'" confirmKey="1"><Number>61412000111</Number></Dial>', false)
            ->assertDontSee('<Say', false);
        $this->assertSame('+61499000333', $line->refresh()->last_buyer);

        // What the seller hears; Plivo waits for 1 itself.
        $this->plivo("/webhooks/plivo/voice/lines/{$line->id}/whisper", ['CallUUID' => 'c-2'])
            ->assertSee('<Speak voice="Polly.Nicole" language="en-AU">SoldSolo. A buyer is calling about 7 Elm Court. Press 1 to take the call.</Speak>', false);

        // Not taken: the assistant answers, listening with GetInput.
        $this->plivo("/webhooks/plivo/voice/lines/{$line->id}/after", ['DialStatus' => 'no-answer', 'From' => '61499000333', 'CallUUID' => 'c-1'])
            ->assertSee('<GetInput action="'.route('webhooks.plivo.voice.turn', ['line' => $line->id]).'" method="POST" inputType="speech" language="en-AU"', false);

        // Taken: the minutes come from Plivo's call record of the seller's leg.
        Http::swap(new Factory);
        Http::fake(['https://api.plivo.test/v1/Account/MATEST/Call/b-leg-1/' => Http::response(['bill_duration' => 125, 'call_duration' => 125]), '*' => Http::response(['message_uuid' => ['pm-2']])]);
        $this->plivo("/webhooks/plivo/voice/lines/{$line->id}/after", ['DialStatus' => 'completed', 'DialBLegUUID' => 'b-leg-1', 'From' => '61499000333', 'CallUUID' => 'c-3'])
            ->assertSee('<Hangup/>', false);
        $this->assertSame(125, $line->refresh()->forwarded_seconds);

        // The AI's turn reads Plivo's "Speech".
        $this->plivo("/webhooks/plivo/voice/lines/{$line->id}/turn", ['Speech' => 'How many bedrooms?', 'From' => '61499000333', 'CallUUID' => 'c-1'])->assertOk()->assertSee('<Speak', false);

        // Hang-up: the call's minutes are counted.
        $this->plivo('/webhooks/plivo/voice/status', ['To' => '61481000222', 'From' => '61499000333', 'CallUUID' => 'c-1', 'Duration' => '61', 'HangupCause' => 'NORMAL_CLEARING'])->assertNoContent();
        $this->assertSame(125 + 61, $line->refresh()->seconds_used); // the call put through, then the whole call
    }

    public function test_the_plivo_shared_number_asks_for_the_code(): void
    {
        $line = $this->line($this->listing(), ['kind' => 'shared', 'number' => '+61480111222', 'code' => '4821']);
        $this->plivo('/webhooks/plivo/voice', ['To' => '61480111222', 'From' => '61499000333', 'CallUUID' => 'c-1'])
            ->assertSee('<GetDigits action="'.route('webhooks.plivo.voice.code').'" method="POST" numDigits="4"', false);
        $this->plivo('/webhooks/plivo/voice/code', ['To' => '61480111222', 'From' => '61499000333', 'CallUUID' => 'c-1', 'Digits' => '4821'])
            ->assertSee('confirmSound="'.route('webhooks.plivo.voice.whisper', ['line' => $line->id]).'"', false);
        $this->plivo('/webhooks/plivo/voice/code', ['To' => '61480111222', 'From' => '61499000333', 'CallUUID' => 'c-1', 'Digits' => '0000'])
            ->assertSee('Sorry, that code didn&apos;t match a listing.', false);
    }

    public function test_texts_go_through_plivos_api_without_the_plus(): void
    {
        $this->line($this->listing(), ['forward_texts' => true]);
        $nonce = 'n9';
        $text = ['To' => '61481000222', 'From' => '61499000333', 'Text' => 'Is it still for sale?', 'MessageUUID' => 'm-1'];
        $this->post('/webhooks/plivo/messages', $text, ['X-Plivo-Signature-V2' => PlivoClient::signV2(url('/webhooks/plivo/messages'), $nonce, 'plivo-secret'), 'X-Plivo-Signature-V2-Nonce' => $nonce])->assertOk();
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.plivo.test/v1/Account/MATEST/Message/' && $r['src'] === '61481000222' && $r['dst'] === '61412000111'
            && str_ends_with((string) $r['text'], ': buyer about 7 Elm Court: Is it still for sale? (Reply to this text to answer them.)'));
        $this->assertTrue(Message::query()->where('body', 'Is it still for sale?')->exists());
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'twilio'));
    }

    public function test_new_numbers_come_from_the_chosen_provider_and_each_line_keeps_its_own(): void
    {
        Http::swap(new Factory);
        Http::fake([
            'https://api.plivo.test/v1/Account/MATEST/PhoneNumber/?*' => Http::response(['objects' => [['number' => '61481555666']]]),
            'https://api.plivo.test/v1/Account/MATEST/PhoneNumber/61481555666/' => Http::response(['numbers' => [['number' => '61481555666', 'status' => 'Success']]], 201),
            '*' => Http::response([], 204),
        ]);
        $listing = $this->listing();
        $this->ownNumberPaid($listing); // Sprint 73.3: a number of its own is an add-on
        $line = app(PrivateLines::class)->setUp($listing);
        $this->assertNotNull($line);
        $this->assertSame(['plivo', 'dedicated', '+61481555666', '61481555666'], [$line->provider, $line->kind, $line->number, $line->twilio_sid]);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/PhoneNumber/61481555666/') && $r['app_id'] === 'APP1');

        // A Twilio line from before keeps working on Twilio after the switch, and is released there.
        $old = $this->line($this->listing(['street_number' => '9']), ['provider' => 'twilio', 'number' => '+61481000999', 'twilio_sid' => 'PN9']);
        $listing->forceFill(['status' => ListingStatus::Sold])->save();
        $old->listing?->forceFill(['status' => ListingStatus::Sold])->save();
        ListingPhoneLine::query()->whereKey([$line->id, $old->id])->update(['closed_at' => now()->subDays(40)]);
        app(PhoneLines::class)->tidy();
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && $r->url() === 'https://api.plivo.test/v1/Account/MATEST/Number/61481555666/');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_contains($r->url(), 'api.twilio.test') && str_contains($r->url(), 'PN9'));
        $this->assertSame(['released', 'released'], [$line->refresh()->status, $old->refresh()->status]);

        // Without the add-on, Plivo's shared number with a code.
        $shared = app(PrivateLines::class)->setUp($this->listing(['street_number' => '11']));
        $this->assertSame(['plivo', 'shared', '+61480111222'], [$shared?->provider, $shared?->kind, $shared?->number]);
        $this->assertMatchesRegularExpression('/^\d{4}$/', (string) $shared?->code);
    }

    private function ownNumberPaid(Listing $listing): void
    {
        $addon = SellerPackage::query()->whereNull('storefront_id')->where('slug', PrivateLines::OWN_NUMBER)->firstOrFail();
        $order = Order::query()->create(['public_id' => strtolower((string) Str::ulid()), 'kind' => OrderKind::SellerPackage,
            'status' => OrderStatus::Paid, 'listing_id' => $listing->id, 'user_id' => $this->seller->id, 'buyer_name' => 'Kate', 'buyer_email' => 'kate@example.com',
            'subtotal_cents' => $addon->price_cents, 'discount_cents' => 0, 'total_cents' => $addon->price_cents, 'gst_cents' => 0]);
        $order->items()->create(['seller_package_id' => $addon->id, 'description' => $addon->name, 'quantity' => 1, 'unit_price_cents' => $addon->price_cents, 'total_cents' => $addon->price_cents, 'is_addon' => true]);
    }

    public function test_hq_costs_use_the_lines_own_provider(): void
    {
        $plivo = $this->line($this->listing(), ['seconds_used' => 600, 'forwarded_seconds' => 600, 'texts_used' => 20, 'texts_in' => 10, 'texts_out' => 10]);
        $twilio = $this->line($this->listing(['street_number' => '9']), ['provider' => 'twilio', 'number' => '+61481000999', 'seconds_used' => 600, 'forwarded_seconds' => 600, 'texts_used' => 20, 'texts_in' => 10, 'texts_out' => 10]);
        // 10 min in, 10 min put through, 10 texts in and on.
        $this->assertSame(round(5.00 + 10 * 0.0075 + 10 * 0.073 + 10 * (0.0451 + 0.003), 2), PrivateLines::cost($plivo));
        $this->assertSame(round(8.25 + 10 * 0.01 + 10 * 0.075 + 10 * (0.0515 + 0.0075), 2), PrivateLines::cost($twilio));
    }
}
