<?php

declare(strict_types=1);

namespace Tests\Feature\Voice;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Payments;
use App\Domain\Inbox\Models\Message;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Listing\Review\ListingApprovals;
use App\Domain\Listing\Review\ListingReview;
use App\Domain\Listing\Review\ReviewStatus;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Voice\Models\ListingPhoneLine;
use App\Domain\Voice\Notifications\PrivateNumberLimitReached;
use App\Domain\Voice\PrivateLines;
use App\Models\User;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 71.5 (Wes's minutes, point 7): private sellers' private numbers, their mobile never shown, consent first. */
class PrivateNumberTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'inertia.ssr.enabled' => false,
            'messaging.twilio.account_sid' => 'ACtest', 'messaging.twilio.auth_token' => 'secret', 'messaging.twilio.base_url' => 'https://api.twilio.test',
            'messaging.twilio.sms_from' => '+61400000000', 'messaging.voice.shared_number' => '+61291234567',
        ]);
        Notification::fake();
        Queue::fake();
        Http::fake(['*' => Http::response(['sid' => 'SM1', 'status' => 'queued'])]);
        $this->app->instance(AiClient::class, new FakeAiClient);
        $this->travelTo(Carbon::parse('2027-01-04 10:00', 'Australia/Sydney')); // Monday morning
        $this->seed(SellerPackageSeeder::class);
        $this->seller = User::factory()->create(['name' => 'Kate Seller', 'phone' => '0412 000 111', 'signed_up_as' => 'seller']);
    }

    private function listing(array $attributes = []): Listing
    {
        $package = SellerPackage::query()->whereNull('storefront_id')->where('slug', 'plus')->firstOrFail();

        return Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'street_number' => '7',
            'street_name' => 'Elm Court', 'suburb_name' => 'Seaview', 'state' => 'NSW', 'seller_package_id' => $package->id, ...$attributes]);
    }

    private function line(Listing $listing, array $attributes = []): ListingPhoneLine
    {
        return ListingPhoneLine::query()->create(['listing_id' => $listing->id, 'kind' => 'dedicated', 'number' => '+61481000222', 'status' => 'active',
            'mode' => 'private', 'minutes_limit' => 60, 'texts_limit' => 100, 'period_starts_at' => now(), 'transfer_enabled' => true, 'transfer_to' => '+61412000111',
            'transfer_hours' => ['from' => '08:00', 'to' => '20:00', 'days' => [1, 2, 3, 4, 5, 6, 7]], ...$attributes]);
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

    public function test_the_sellers_own_mobile_is_never_shown(): void
    {
        $listing = $this->listing(['show_seller_phone' => true]);
        $page = app(PublicListings::class)->page($listing);

        $this->assertNull($page['seller_phone']);
        $this->assertNull($page['contact']['phone'] ?? null);

        // Sprint 71.10: the private number is what buyers see, for calls and, on a number of its own, texts.
        $this->line($listing);
        $page = app(PublicListings::class)->page($listing->refresh());
        $this->assertSame(['number' => '0481 000 222', 'tel' => '+61481000222', 'code' => null, 'private' => true, 'texts' => true, 'sms' => '+61481000222'], $page['phone_line']);
    }

    public function test_the_seller_agrees_first_and_the_number_is_set_up_when_the_listing_goes_live(): void
    {
        $draft = $this->listing(['status' => ListingStatus::Draft, 'state' => 'QLD']); // QLD: no contract needed before going live
        $this->actingAs($this->seller)->post("/seller/listings/{$draft->public_id}/privacy-consent", [])->assertSessionHasErrors('agree');
        $this->actingAs($this->seller)->post("/seller/listings/{$draft->public_id}/privacy-consent", ['agree' => true])
            ->assertSessionHas('status', 'Thanks. Your private number is set up when your listing goes live.');
        $this->assertNotNull($draft->refresh()->privacy_consent_at);
        $this->assertNull(ListingPhoneLine::query()->where('listing_id', $draft->id)->first()); // not live yet

        // HQ approves: the number is set up, with the package's monthly limits and the seller's mobile.
        $review = ListingReview::query()->create(['listing_id' => $draft->id, 'status' => ReviewStatus::Pending, 'submitted_at' => now(), 'due_at' => now()->addDay()]);
        $admin = User::factory()->superAdmin()->create();
        app(ListingApprovals::class)->approve($review, $admin);
        $line = ListingPhoneLine::query()->where('listing_id', $draft->id)->firstOrFail();
        $this->assertSame('private', $line->mode);
        $this->assertSame('+61412000111', $line->transfer_to);
        $package = SellerPackage::query()->findOrFail($draft->seller_package_id);
        $this->assertSame($package->line_minutes_month, $line->minutes_limit);
        $this->assertSame($package->line_texts_month, $line->texts_limit);

        // The Studio and My sale show it.
        $this->actingAs($this->seller)->get('/seller')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('listings.0.private_number.consented', true)
            ->where('listings.0.private_number.number', $line->display()));
    }

    public function test_without_agreement_no_number_is_set_up(): void
    {
        $listing = $this->listing();
        $this->assertNull(app(PrivateLines::class)->setUp($listing));
        $this->actingAs($this->seller)->get("/seller/listings/{$listing->public_id}/edit")
            ->assertInertia(fn (AssertableInertia $p) => $p->where('listing.private_number.consented', false)->where('listing.private_number.number', null));
    }

    public function test_a_buyers_call_is_put_through_with_press_1_and_the_ai_answers_otherwise(): void
    {
        $line = $this->line($this->listing());

        $this->twilio('/webhooks/twilio/voice', ['To' => '+61481000222', 'From' => '+61499000333', 'CallSid' => 'CA1'])->assertOk()
            ->assertSee('<Dial callerId="+61481000222"', false)
            ->assertSee('<Number url="'.route('webhooks.twilio.voice.whisper', ['line' => $line->id]).'" method="POST">+61412000111</Number>', false)
            ->assertSee('action="'.route('webhooks.twilio.voice.after', ['line' => $line->id]).'"', false);
        $this->assertSame('+61499000333', $line->refresh()->last_buyer);

        $this->twilio("/webhooks/twilio/voice/lines/{$line->id}/whisper", ['CallSid' => 'CA2'])->assertSee('A buyer is calling about 7 Elm Court. Press 1 to take the call.', false);
        $this->assertSame('<?xml version="1.0" encoding="UTF-8"?><Response></Response>', $this->twilio("/webhooks/twilio/voice/lines/{$line->id}/whisper/answer", ['Digits' => '1'])->getContent());
        $this->twilio("/webhooks/twilio/voice/lines/{$line->id}/whisper/answer", ['Digits' => ''])->assertSee('<Hangup/>', false);

        // The seller didn't take it: the assistant answers.
        $this->twilio("/webhooks/twilio/voice/lines/{$line->id}/after", ['DialCallStatus' => 'no-answer', 'From' => '+61499000333', 'CallSid' => 'CA1'])
            ->assertSee('<Gather input="speech"', false);
        // The seller took it: the minutes are counted.
        $this->twilio("/webhooks/twilio/voice/lines/{$line->id}/after", ['DialCallStatus' => 'completed', 'DialCallDuration' => '125', 'From' => '+61499000333', 'CallSid' => 'CA3'])
            ->assertSee('<Hangup/>', false);
        $this->assertSame(125, $line->refresh()->forwarded_seconds);

        // At night, the assistant answers straight away.
        $this->travelTo(Carbon::parse('2027-01-04 22:00', 'Australia/Sydney'));
        $this->twilio('/webhooks/twilio/voice', ['To' => '+61481000222', 'From' => '+61499000333', 'CallSid' => 'CA4'])->assertSee('<Gather input="speech"', false);
    }

    public function test_texts_go_both_ways_with_the_address_in_front_and_stop_at_the_monthly_limit(): void
    {
        $listing = $this->listing();
        $line = $this->line($listing, ['forward_texts' => true]); // Sprint 73.2: the seller chose texts on their mobile too

        $this->twilio('/webhooks/twilio/messages', ['To' => '+61481000222', 'From' => '+61499000333', 'Body' => 'Is it still for sale?', 'MessageSid' => 'SMa'])->assertOk();
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/Messages.json') && $r['To'] === '+61412000111' && $r['From'] === '+61481000222'
            && str_ends_with((string) $r['Body'], ': buyer about 7 Elm Court: Is it still for sale? (Reply to this text to answer them.)'));
        $this->assertTrue(Message::query()->where('body', 'Is it still for sale?')->where('channel', 'sms')->exists());

        // The seller replies from their mobile: it goes to the buyer from the private number.
        Http::fake(['*' => Http::response(['sid' => 'SM2', 'status' => 'queued'])]);
        $this->twilio('/webhooks/twilio/messages', ['To' => '+61481000222', 'From' => '+61412000111', 'Body' => 'Yes, come Saturday at 10.', 'MessageSid' => 'SMb'])->assertOk();
        Http::assertSent(fn (HttpRequest $r) => ($r['To'] ?? null) === '+61499000333' && $r['From'] === '+61481000222' && $r['Body'] === 'Yes, come Saturday at 10.');
        $this->assertTrue(Message::query()->where('body', 'Yes, come Saturday at 10.')->where('direction', 'out')->exists());

        // Over the limit: still in the inbox, not sent on.
        $line->refresh()->forceFill(['texts_used' => 100])->save();
        Http::fake(['*' => Http::response(['sid' => 'SM3', 'status' => 'queued'])]);
        $this->twilio('/webhooks/twilio/messages', ['To' => '+61481000222', 'From' => '+61499000333', 'Body' => 'Thanks!', 'MessageSid' => 'SMc'])->assertOk();
        Http::assertNothingSent();
        $this->assertTrue(Message::query()->where('body', 'Thanks!')->exists());
    }

    public function test_hq_sees_each_numbers_use_and_cost_and_sets_the_limits(): void
    {
        $line = $this->line($this->listing(), ['seconds_used' => 600, 'forwarded_seconds' => 300, 'texts_used' => 20, 'texts_in' => 12, 'texts_out' => 8]);
        // US$8.25 number + 10 min x $0.01 + 5 min x $0.075 + 12 texts in x $0.0075 + 8 out x $0.0515 (Sprint 73.2: counted apart)
        $this->assertSame(round(8.25 + 0.10 + 0.375 + 12 * 0.0075 + 8 * 0.0515, 2), PrivateLines::cost($line));

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/private-selling/numbers')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('admin/private-numbers')
            ->where('numbers.0.number', '0481 000 222')
            ->where('numbers.0.minutes', 10)
            ->where('numbers.0.texts', 20)
            ->has('packages'));

        $package = SellerPackage::query()->whereNull('storefront_id')->where('slug', 'plus')->firstOrFail();
        $this->actingAs($admin)->put("/admin/pricing/packages/{$package->id}", [
            'name' => $package->name, 'summary' => $package->summary, 'price' => $package->price_cents / 100, 'billing_note' => $package->billing_note,
            'features' => $package->features, 'line_minutes_month' => 90, 'line_texts_month' => 150,
        ])->assertSessionHasNoErrors();
        $this->assertSame(90, $package->refresh()->line_minutes_month);
        $this->assertSame(150, $package->line_texts_month);
    }

    public function test_the_demo_gives_a_fictional_number_and_a_test_buyer_text(): void
    {
        config(['soldly.demo.enabled' => true]);
        $listing = $this->listing(['privacy_consent_at' => now()]);
        $line = app(PrivateLines::class)->setUp($listing);
        $this->assertNotNull($line);
        // Sprint 73.3: the shared number with a code, unless the seller bought a number of their own.
        $this->assertSame(['shared', '+61291234567'], [$line->kind, $line->number]);
        $this->assertMatchesRegularExpression('/^\d{4}$/', (string) $line->code);

        // Sprint 73.2: the inbox only, until the seller chooses texts on their mobile too.
        $this->actingAs($this->seller)->post("/seller/listings/{$listing->public_id}/private-number/try")->assertSessionHas('status', 'A test buyer texted your private number. See it in your inbox.');
        Http::assertNothingSent();
        $this->assertTrue(Message::query()->where('body', 'Hi, is the home still for sale? Could I see it on Saturday morning?')->exists());
        $this->actingAs($this->seller)->post("/seller/listings/{$listing->public_id}/private-number/forward", ['on' => true])->assertSessionHas('status', 'Buyer texts now also come to your mobile.');
        $this->actingAs($this->seller)->post("/seller/listings/{$listing->public_id}/private-number/try")->assertSessionHasNoErrors();
        Http::assertSent(fn (HttpRequest $r) => ($r['To'] ?? null) === '+61412000111' && str_contains((string) $r['Body'], 'buyer about 7 Elm Court'));
    }

    /** Sprint 71.11: the seller is told once when the month runs out, buys more, and next month starts from the package again. */
    public function test_the_seller_buys_more_minutes_and_texts_and_the_month_resets(): void
    {
        $listing = $this->listing();
        $line = $this->line($listing, ['texts_used' => 100]);

        // Over the texts: the buyer's text stays in the inbox and the seller is told, once.
        $this->twilio('/webhooks/twilio/messages', ['To' => '+61481000222', 'From' => '+61499000333', 'Body' => 'Still for sale?', 'MessageSid' => 'SMx'])->assertOk();
        $this->twilio('/webhooks/twilio/messages', ['To' => '+61481000222', 'From' => '+61499000333', 'Body' => 'Hello?', 'MessageSid' => 'SMy'])->assertOk();
        Notification::assertSentToTimes($this->seller, PrivateNumberLimitReached::class, 1);
        $this->actingAs($this->seller)->get('/seller')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('listings.0.private_number.texts_used', 102)
            ->where('listings.0.private_number.top_up.url', "/seller/listings/{$listing->public_id}/package?addon=number-top-up"));

        // The seller pays for the top-up: 30 more minutes and 50 more texts this month.
        $addon = SellerPackage::query()->whereNull('storefront_id')->where('slug', PrivateLines::TOP_UP)->firstOrFail();
        $order = Order::query()->create(['public_id' => strtolower((string) Str::ulid()), 'kind' => OrderKind::SellerPackage, 'status' => OrderStatus::Pending,
            'listing_id' => $listing->id, 'user_id' => $this->seller->id, 'buyer_name' => 'Kate', 'buyer_email' => 'kate@example.com',
            'subtotal_cents' => 1500, 'discount_cents' => 0, 'total_cents' => 1500, 'gst_cents' => 136]);
        $order->items()->create(['seller_package_id' => $addon->id, 'description' => $addon->name, 'quantity' => 1, 'unit_price_cents' => 1500, 'total_cents' => 1500, 'is_addon' => true]);
        app(Payments::class)->markPaid($order, 'pi_top', 'card');
        $line->refresh();
        $this->assertSame(90, $line->minutes_limit);
        $this->assertSame(150, $line->texts_limit);
        $this->assertNull($line->limit_told_at);

        // A month later: back to the package's limits, nothing used.
        $this->travel(32)->days();
        app(PrivateLines::class)->rollMonth($line->refresh());
        $package = SellerPackage::query()->findOrFail($listing->seller_package_id);
        $this->assertSame([$package->line_minutes_month, $package->line_texts_month, 0], [$line->minutes_limit, $line->texts_limit, $line->texts_used]);
    }

    /** Sprint 71.11: Pricing shows what the private number costs, and HQ sets what the top-up adds. */
    public function test_hq_sees_the_cost_and_sets_the_top_up(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/pricing')->assertInertia(fn (AssertableInertia $p) => $p->where('numberCosts.number_month', 8.25)->has('numberCosts.forward_minute'));
        $addon = SellerPackage::query()->whereNull('storefront_id')->where('slug', PrivateLines::TOP_UP)->firstOrFail();
        $this->actingAs($admin)->put("/admin/pricing/packages/{$addon->id}", [
            'name' => $addon->name, 'summary' => $addon->summary, 'price' => 20, 'billing_note' => $addon->billing_note, 'features' => $addon->features,
            'line_minutes_month' => 45, 'line_texts_month' => 80,
        ])->assertSessionHasNoErrors();
        $this->assertSame([2000, 45, 80], [$addon->refresh()->price_cents, $addon->line_minutes_month, $addon->line_texts_month]);
    }
}
