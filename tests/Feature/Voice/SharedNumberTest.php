<?php

declare(strict_types=1);

namespace Tests\Feature\Voice;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Inbox\Channels\ChannelRegistry;
use App\Domain\Inbox\Inbox;
use App\Domain\Inbox\Jobs\SendConversationMessage;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\Message;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Messaging\PlivoClient;
use App\Domain\Voice\Models\ListingPhoneLine;
use App\Models\User;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Sprint 73.2: one shared number for calls and texts, with a code; returning buyers need none; texts to the inbox. */
class SharedNumberTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private const SHARED = '+61480111222';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'inertia.ssr.enabled' => false,
            'messaging.twilio.account_sid' => 'ACtest', 'messaging.twilio.auth_token' => 'secret', 'messaging.twilio.base_url' => 'https://api.twilio.test',
            'messaging.twilio.sms_from' => '+61400000000', 'messaging.voice.shared_number' => self::SHARED,
            'messaging.plivo.auth_id' => 'MATEST', 'messaging.plivo.auth_token' => 'plivo-secret', 'messaging.plivo.base_url' => 'https://api.plivo.test',
            'messaging.plivo.shared_number' => '+61480999888',
        ]);
        Notification::fake();
        Queue::fake();
        Http::fake(['*' => Http::response(['sid' => 'SM1', 'status' => 'queued', 'message_uuid' => ['pm-1']])]);
        $this->app->instance(AiClient::class, new FakeAiClient);
        $this->travelTo(Carbon::parse('2027-01-04 10:00', 'Australia/Sydney'));
        $this->seed(SellerPackageSeeder::class);
        $this->seller = User::factory()->create(['name' => 'Kate Seller', 'phone' => '0412 000 111', 'signed_up_as' => 'seller']);
    }

    private function listing(array $attributes = []): Listing
    {
        $package = SellerPackage::query()->whereNull('storefront_id')->where('slug', 'plus')->firstOrFail();

        return Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'street_number' => '7',
            'street_name' => 'Elm Court', 'suburb_name' => 'Seaview', 'state' => 'NSW', 'seller_package_id' => $package->id, ...$attributes]);
    }

    private function line(Listing $listing, string $code, array $attributes = []): ListingPhoneLine
    {
        return ListingPhoneLine::query()->create(['listing_id' => $listing->id, 'kind' => 'shared', 'number' => self::SHARED, 'code' => $code, 'status' => 'active',
            'mode' => 'private', 'minutes_limit' => 60, 'texts_limit' => 100, 'period_starts_at' => now(), 'transfer_enabled' => true, 'transfer_to' => '+61412000111',
            'transfer_hours' => ['from' => '08:00', 'to' => '20:00', 'days' => [1, 2, 3, 4, 5, 6, 7]], ...$attributes]);
    }

    /** @param array<string, string> $params */
    private function twilio(string $path, array $params): TestResponse
    {
        $data = url($path);
        ksort($params);
        foreach ($params as $k => $v) {
            $data .= $k.$v;
        }

        return $this->post($path, $params, ['X-Twilio-Signature' => base64_encode(hash_hmac('sha1', $data, 'secret', true))]);
    }

    private function text(string $body, string $from = '+61499000333'): void
    {
        $this->twilio('/webhooks/twilio/messages', ['To' => self::SHARED, 'From' => $from, 'Body' => $body, 'MessageSid' => 'SM'.random_int(1, 99999)])->assertOk();
    }

    public function test_a_text_with_the_code_goes_to_that_listings_inbox_only_and_the_buyer_needs_no_code_next_time(): void
    {
        $elm = $this->line($this->listing(), '4821');
        $oak = $this->line($this->listing(['street_number' => '9', 'street_name' => 'Oak Street']), '5930');

        $this->text('4821 Is it still for sale?');
        $this->assertTrue(Message::query()->where('body', 'Is it still for sale?')->whereHas('conversation', fn ($q) => $q->where('listing_id', $elm->listing_id))->exists());
        Http::assertNothingSent(); // the inbox only: no text to the seller's phone
        $this->assertSame([1, 0], [$elm->refresh()->texts_in, $elm->texts_out]);

        // Next text, no code: the same listing.
        $this->text('Can I see it Saturday?');
        $this->assertTrue(Message::query()->where('body', 'Can I see it Saturday?')->whereHas('conversation', fn ($q) => $q->where('listing_id', $elm->listing_id))->exists());
        // A code for another listing moves the conversation there.
        $this->text('5930: what about this one?');
        $this->assertTrue(Message::query()->where('body', 'what about this one?')->whereHas('conversation', fn ($q) => $q->where('listing_id', $oak->listing_id))->exists());
        $this->text('And the strata fees?');
        $this->assertTrue(Message::query()->where('body', 'And the strata fees?')->whereHas('conversation', fn ($q) => $q->where('listing_id', $oak->listing_id))->exists());
    }

    public function test_an_unknown_buyer_without_a_code_is_asked_for_it_once_a_day(): void
    {
        $this->line($this->listing(), '4821');
        $this->text('Hi, is it available?', '+61499000777');
        Http::assertSent(fn (HttpRequest $r) => ($r['To'] ?? null) === '+61499000777' && $r['From'] === self::SHARED
            && str_contains((string) $r['Body'], 'Please start it with the 4-digit code shown on the listing, for example: 4821 Is it still for sale?'));
        Http::fake(['*' => Http::response(['sid' => 'SM2', 'status' => 'queued'])]);
        $this->text('Hello?', '+61499000777');
        Http::assertNothingSent();
        $this->assertSame(0, Message::query()->count());
    }

    public function test_with_forwarding_on_the_seller_gets_it_on_their_phone_and_replies_by_text_from_the_shared_number(): void
    {
        $this->line($this->listing(), '4821', ['forward_texts' => true]);
        $this->text('4821 Is it still for sale?');
        Http::assertSent(fn (HttpRequest $r) => ($r['To'] ?? null) === '+61412000111' && $r['From'] === self::SHARED
            && str_ends_with((string) $r['Body'], ': buyer about 7 Elm Court: Is it still for sale? (Reply to this text to answer them.)'));

        Http::fake(['*' => Http::response(['sid' => 'SM3', 'status' => 'queued'])]);
        $this->text('Yes, come Saturday at 10.', '+61412000111'); // the seller, from their mobile
        Http::assertSent(fn (HttpRequest $r) => ($r['To'] ?? null) === '+61499000333' && $r['From'] === self::SHARED && $r['Body'] === 'Yes, come Saturday at 10.');
    }

    public function test_a_returning_caller_skips_the_code(): void
    {
        $line = $this->line($this->listing(), '4821');
        $this->twilio('/webhooks/twilio/voice', ['To' => self::SHARED, 'From' => '+61499000333', 'CallSid' => 'CA1'])->assertSee('numDigits="4"', false);
        $this->twilio('/webhooks/twilio/voice/code', ['To' => self::SHARED, 'From' => '+61499000333', 'CallSid' => 'CA1', 'Digits' => '4821'])
            ->assertSee('<Number url="'.route('webhooks.twilio.voice.whisper', ['line' => $line->id]).'"', false);
        // Calling again: straight through.
        $this->twilio('/webhooks/twilio/voice', ['To' => self::SHARED, 'From' => '+61499000333', 'CallSid' => 'CA2'])
            ->assertDontSee('numDigits="4"', false)->assertSee('<Number url="'.route('webhooks.twilio.voice.whisper', ['line' => $line->id]).'"', false);
        // After the listing is sold, the code again.
        $line->listing?->forceFill(['status' => ListingStatus::Sold])->save();
        $line->forceFill(['status' => 'off'])->save();
        $this->twilio('/webhooks/twilio/voice', ['To' => self::SHARED, 'From' => '+61499000333', 'CallSid' => 'CA3'])->assertSee('numDigits="4"', false);
    }

    public function test_the_sellers_inbox_reply_goes_from_the_listings_number_at_its_provider(): void
    {
        $twilioLine = $this->line($this->listing(), '4821');
        $this->text('4821 Is it still for sale?');
        $conversation = Conversation::query()->where('listing_id', $twilioLine->listing_id)->firstOrFail();
        $message = app(Inbox::class)->reply($conversation, $this->seller, 'Yes! Saturday at 10?', 'sms');
        (new SendConversationMessage($message->id))->handle(app(ChannelRegistry::class));
        Http::assertSent(fn (HttpRequest $r) => ($r['To'] ?? null) === '+61499000333' && $r['From'] === self::SHARED && str_starts_with((string) $r['Body'], 'Yes! Saturday at 10?'));
        $this->assertSame(1, $twilioLine->refresh()->texts_out);

        // A Plivo line's reply goes through Plivo, from Plivo's shared number.
        $plivoListing = $this->listing(['street_number' => '9']);
        $plivoLine = $this->line($plivoListing, '7777', ['provider' => 'plivo', 'number' => '+61480999888']);
        $nonce = 'n1';
        $params = ['To' => '61480999888', 'From' => '61499000444', 'Text' => '7777 Hello', 'MessageUUID' => 'm-1'];
        $this->post('/webhooks/plivo/messages', $params, ['X-Plivo-Signature-V2' => PlivoClient::signV2(url('/webhooks/plivo/messages'), $nonce, 'plivo-secret'), 'X-Plivo-Signature-V2-Nonce' => $nonce])->assertOk();
        $conversation = Conversation::query()->where('listing_id', $plivoListing->id)->firstOrFail();
        Http::fake(['*' => Http::response(['message_uuid' => ['pm-9']])]);
        $message = app(Inbox::class)->reply($conversation, $this->seller, 'Hi there', 'sms');
        (new SendConversationMessage($message->id))->handle(app(ChannelRegistry::class));
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.plivo.test/v1/Account/MATEST/Message/' && $r['src'] === '61480999888' && $r['dst'] === '61499000444');
        $this->assertSame(1, $plivoLine->refresh()->texts_out);
    }

    public function test_buyers_see_text_with_the_code_filled_in_and_the_seller_sees_the_code(): void
    {
        $listing = $this->listing();
        $this->line($listing, '4821');
        $page = app(PublicListings::class)->page($listing->refresh());
        $this->assertSame(['number' => '0480 111 222', 'tel' => '+61480111222,,,4821', 'code' => '4821', 'private' => true, 'texts' => true, 'sms' => '+61480111222?&body=4821%20'], $page['phone_line']);

        $this->actingAs($this->seller)->get('/seller')->assertInertia(fn ($p) => $p->where('listings.0.private_number.code', '4821')
            ->where('listings.0.private_number.texts', true)->where('listings.0.private_number.forward_texts', false));
        $this->actingAs($this->seller)->post("/seller/listings/{$listing->public_id}/private-number/forward", ['on' => true])->assertSessionHas('status', 'Buyer texts now also come to your mobile.');
        $this->actingAs(User::factory()->create(['signed_up_as' => 'seller']))->post("/seller/listings/{$listing->public_id}/private-number/forward", ['on' => false])->assertNotFound();
        $this->assertTrue((bool) ListingPhoneLine::query()->where('listing_id', $listing->id)->value('forward_texts'));
    }
}
