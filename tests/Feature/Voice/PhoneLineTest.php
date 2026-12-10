<?php

namespace Tests\Feature\Voice;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Inbox\Models\Message;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Syndication\Reaxml\ReaxmlExporter;
use App\Domain\Voice\Models\ListingPhoneLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Sprint 16.2: the AI phone line for each listing. */
class PhoneLineTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private FakeAiClient $ai;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'inertia.ssr.enabled' => false,
            'messaging.twilio.account_sid' => 'ACtest', 'messaging.twilio.auth_token' => 'secret', 'messaging.twilio.base_url' => 'https://api.twilio.test',
            'messaging.twilio.sms_from' => '+61400000000', 'messaging.voice.shared_number' => '+61291234567',
        ]);
        Notification::fake();
        Http::fake(fn (HttpRequest $r) => match (true) {
            str_contains($r->url(), 'AvailablePhoneNumbers') => Http::response(['available_phone_numbers' => [['phone_number' => '+61481000222']]]),
            str_ends_with($r->url(), 'IncomingPhoneNumbers.json') => Http::response(['sid' => 'PN1', 'phone_number' => '+61481000222']),
            default => Http::response(['sid' => 'SM1', 'status' => 'queued']),
        });
        $this->travelTo(Carbon::parse('2026-12-14 10:00', 'Australia/Sydney')); // Monday morning
        $this->seller = User::factory()->create(['name' => 'Kate Seller', 'phone' => '0412 000 111']);
        $this->ai = new FakeAiClient;
        $this->app->instance(AiClient::class, $this->ai);
    }

    private function listing(array $attributes = []): Listing
    {
        return Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'street_number' => '7', 'street_name' => 'Elm Court',
            'suburb_name' => 'Seaview', 'state' => 'NSW', 'bedrooms' => 4, 'display_street_address' => true, 'price_min' => 1150000, 'price_max' => 1250000, 'price_display' => '$1.15m - $1.25m', ...$attributes]);
    }

    /** @param  array<string, string>  $params */
    private function twilio(string $path, array $params): TestResponse
    {
        $url = url($path);
        ksort($params);
        $data = $url;
        foreach ($params as $k => $v) {
            $data .= $k.$v;
        }

        return $this->post($path, $params, ['X-Twilio-Signature' => base64_encode(hash_hmac('sha1', $data, 'secret', true))]);
    }

    private function on(Listing $listing): ListingPhoneLine
    {
        $this->actingAs($this->seller)->post("/seller/listings/{$listing->public_id}/phone-line")->assertRedirect();

        return ListingPhoneLine::query()->where('listing_id', $listing->id)->firstOrFail();
    }

    public function test_a_shared_line_with_a_code_shows_on_the_listing_and_answers_calls(): void
    {
        $listing = $this->listing();
        $line = $this->on($listing);
        $this->assertSame('shared', $line->kind);
        $this->assertMatchesRegularExpression('/^\d{4}$/', (string) $line->code);
        $this->assertSame('+61412000111', $line->transfer_to);

        $page = app(PublicListings::class)->page($listing);
        $this->assertSame('(02) 9123 4567', $page['phone_line']['number']);
        $this->assertSame("+61291234567,,,{$line->code}", $page['phone_line']['tel']);

        $this->post('/webhooks/twilio/voice', ['To' => '+61291234567', 'From' => '+61412555101', 'CallSid' => 'CA1'])->assertForbidden(); // unsigned
        $this->twilio('/webhooks/twilio/voice', ['To' => '+61291234567', 'From' => '+61412555101', 'CallSid' => 'CA1'])->assertOk()->assertSee('key in the four-digit code', false);
        $this->twilio('/webhooks/twilio/voice/code', ['To' => '+61291234567', 'From' => '+61412555101', 'CallSid' => 'CA1', 'Digits' => '0000'])->assertSee('didn&apos;t match', false);
        $greeting = $this->twilio('/webhooks/twilio/voice/code', ['To' => '+61291234567', 'From' => '+61412555101', 'CallSid' => 'CA1', 'Digits' => (string) $line->code])->assertOk();
        $greeting->assertSee('<Gather input="speech" language="en-AU"', false)->assertSee('thanks for calling about 7 Elm Court', false)->assertSee('This call isn&apos;t recorded', false)
            ->assertSee('Polly.Olivia-Neural', false);

        $this->ai->push((string) json_encode(['say' => 'It has four bedrooms, and the main has an ensuite.', 'intent' => 'answer', 'inspection_id' => null]));
        $this->twilio("/webhooks/twilio/voice/lines/{$line->id}/turn", ['To' => '+61291234567', 'From' => '+61412555101', 'CallSid' => 'CA1', 'SpeechResult' => 'How many bedrooms are there?'])
            ->assertOk()->assertSee('It has four bedrooms, and the main has an ensuite. Is there anything else?', false);
        $this->assertCount(1, $this->ai->calls); // the chat assistant stays out of phone calls
        $this->assertStringContainsString('THE CALLER SAID: How many bedrooms are there?', $this->ai->calls[0]['content'][0]['text']);

        $this->assertSame(['How many bedrooms are there?', 'It has four bedrooms, and the main has an ensuite.'],
            Message::query()->where('channel', 'voice')->whereIn('direction', ['in', 'out'])->where('body', 'not like', 'Phone call%')->orderBy('id')->pluck('body')->all());

        $this->twilio('/webhooks/twilio/voice/status', ['To' => '+61291234567', 'From' => '+61412555101', 'CallSid' => 'CA1', 'CallStatus' => 'completed', 'CallDuration' => '95'])->assertNoContent();
        $this->assertSame(95, $line->fresh()?->seconds_used);
        $this->assertSame(1, Message::query()->where('body', 'like', 'Phone call ended (2 min)%')->count());
    }

    public function test_buyers_who_want_to_offer_are_passed_to_the_seller_and_put_through_in_hours(): void
    {
        $listing = $this->listing();
        $line = $this->on($listing);
        $call = ['To' => '+61291234567', 'From' => '+61412555101', 'CallSid' => 'CA2'];
        $this->twilio('/webhooks/twilio/voice/code', [...$call, 'Digits' => (string) $line->code]);

        $this->twilio("/webhooks/twilio/voice/lines/{$line->id}/turn", [...$call, 'SpeechResult' => 'Would the owner take an offer of one point one?'])
            ->assertSee('passed your number on', false)->assertSee('<Hangup/>', false);
        $this->assertSame([], $this->ai->calls); // never sent to the AI
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/Messages.json') && $r['To'] === '+61412000111' && str_contains((string) $r['Body'], 'Call them back on 0412 555 101'));

        $this->actingAs($this->seller)->put("/seller/listings/{$listing->public_id}/phone-line", ['transfer_enabled' => true, 'transfer_to' => '0412 000 111', 'from' => '09:00', 'to' => '18:00', 'days' => [1, 2, 3, 4, 5]])
            ->assertRedirect();
        $this->twilio('/webhooks/twilio/voice/code', [...$call, 'CallSid' => 'CA3', 'Digits' => (string) $line->code]);
        $this->twilio("/webhooks/twilio/voice/lines/{$line->id}/turn", [...$call, 'CallSid' => 'CA3', 'SpeechResult' => 'Can I speak to the owner please?'])
            ->assertSee('<Dial callerId="+61291234567"', false)->assertSee('<Number>+61412000111</Number>', false);

        $this->travelTo(Carbon::parse('2026-12-14 21:00', 'Australia/Sydney')); // after hours
        $this->twilio("/webhooks/twilio/voice/lines/{$line->id}/turn", [...$call, 'CallSid' => 'CA4', 'SpeechResult' => 'Can I speak to the owner?'])->assertDontSee('<Dial', false);
    }

    public function test_callers_can_book_an_open_home(): void
    {
        $listing = $this->listing();
        $at = now()->addDays(5)->setTime(10, 0);
        $inspection = Inspection::query()->create(['listing_id' => $listing->id, 'type' => InspectionType::OpenHome, 'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(30)]);
        $line = $this->on($listing);
        $call = ['To' => '+61291234567', 'From' => '+61412555101', 'CallSid' => 'CA5'];
        $this->twilio('/webhooks/twilio/voice/code', [...$call, 'Digits' => (string) $line->code]);

        $this->ai->push((string) json_encode(['say' => 'The open home is on Saturday at 10am.', 'intent' => 'book', 'inspection_id' => $inspection->id]));
        $this->twilio("/webhooks/twilio/voice/lines/{$line->id}/turn", [...$call, 'SpeechResult' => 'Can you book me into the open home?'])->assertSee('Can I take your first and last name', false);
        $this->twilio("/webhooks/twilio/voice/lines/{$line->id}/turn", [...$call, 'SpeechResult' => 'My name is bella buyer.'])->assertSee('Thanks Bella Buyer, you&apos;re booked', false);

        $booking = InspectionBooking::query()->with('contact')->firstOrFail();
        $this->assertSame('Bella Buyer', $booking->contact?->name);
        $this->assertSame('+61412555101', $booking->contact?->mobile);
    }

    public function test_dedicated_numbers_go_to_the_portals_and_closed_homes_say_so(): void
    {
        config(['messaging.voice.bundle_sid' => 'BU1']);
        $package = SellerPackage::query()->create(['slug' => 'plus', 'name' => 'Plus', 'summary' => 'Plus', 'price_cents' => 129500, 'includes_phone_line' => true, 'features' => []]);
        $listing = $this->listing(['seller_package_id' => $package->id]);
        $line = $this->on($listing);

        $this->assertSame(['dedicated', '+61481000222', 'PN1'], [$line->kind, $line->number, $line->twilio_sid]);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'IncomingPhoneNumbers.json') && $r['BundleSid'] === 'BU1' && str_ends_with((string) $r['VoiceUrl'], '/webhooks/twilio/voice'));
        $this->assertStringContainsString('<telephone type="BH">0481 000 222</telephone>', app(ReaxmlExporter::class)->document([$listing->fresh() ?? $listing], null));

        $listing->forceFill(['status' => ListingStatus::Sold])->save();
        $this->twilio('/webhooks/twilio/voice', ['To' => '+61481000222', 'From' => '+61412555101', 'CallSid' => 'CA6'])->assertSee('no longer for sale', false);

        $this->artisan('soldly:phone-lines:tidy')->assertSuccessful();
        $this->assertNotNull($line->fresh()?->closed_at);
        $this->travel(31)->days();
        $this->artisan('soldly:phone-lines:tidy')->assertSuccessful();
        $this->assertSame('released', $line->fresh()?->status);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_contains($r->url(), 'IncomingPhoneNumbers/PN1.json'));
    }

    public function test_used_up_minutes_and_trying_the_line(): void
    {
        $listing = $this->listing();
        $line = $this->on($listing);
        $line->forceFill(['seconds_used' => 300 * 60])->save();
        $this->twilio('/webhooks/twilio/voice/code', ['To' => '+61291234567', 'From' => '+61412555101', 'CallSid' => 'CA7', 'Digits' => (string) $line->code])
            ->assertSee('can&apos;t take more calls right now', false);

        $this->ai->push((string) json_encode(['say' => 'Yes, there is a pool.', 'intent' => 'answer', 'inspection_id' => null]));
        $this->actingAs($this->seller)->postJson("/seller/listings/{$listing->public_id}/phone-line/try", ['speech' => 'Is there a pool?'])->assertOk()
            ->assertJson(['say' => 'Yes, there is a pool.', 'handover' => false]);
        $this->actingAs($this->seller)->postJson("/seller/listings/{$listing->public_id}/phone-line/try", ['speech' => 'What is the lowest price they would accept?'])->assertJsonPath('handover', true);
        $this->assertSame(0, Message::query()->where('channel', 'voice')->count()); // trying writes nothing

        $other = User::factory()->create();
        $this->listing(['seller_id' => $other->id]);
        $this->actingAs($other)->get("/seller/listings/{$listing->public_id}/phone-line")->assertNotFound();
        $this->actingAs($this->seller)->get("/seller/listings/{$listing->public_id}/phone-line")->assertOk()
            ->assertInertia(fn ($page) => $page->component('listing/phone-line')->where('line.code', $line->code)->where('line.minutes_used', 300));
        $this->actingAs($this->seller)->delete("/seller/listings/{$listing->public_id}/phone-line")->assertRedirect();
        $this->assertSame('off', $line->fresh()?->status);
    }
}
