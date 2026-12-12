<?php

namespace Tests\Feature\Offer;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Contact\Contacts;
use App\Domain\Inbox\Inbox;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\Message;
use App\Domain\Inspection\MobileVerification;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Inspection\Notifications\AttendeeThanks;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Offer\Models\ListingOfferSettings;
use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\Notifications\OfferConfirmRequest;
use App\Domain\Offer\Notifications\OfferReceived;
use App\Domain\Offer\Notifications\OfferSentToBuyer;
use App\Domain\Shared\Outbox\OutboxEvent;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class MakeOfferTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00', 'Australia/Sydney'));
        config(['inertia.ssr.enabled' => false, 'inbox.inbound_domain' => 'in.soldly.test', 'soldly.domains.house' => 'homes.soldly.test']);
        Notification::fake();
        $this->seed([SellerPackageSeeder::class, AgencyPlanSeeder::class]);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->seller = User::factory()->create(['name' => 'Kate Seller']);
        $this->listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'listed_at' => now()->subDays(3),
            'sale_method' => SaleMethod::PrivateTreaty, 'street_number' => '12', 'street_name' => 'Harbour St', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095',
            'seller_package_id' => SellerPackage::query()->where('slug', 'plus')->value('id')]);
        $this->mock(MobileVerification::class, function ($mock): void {
            $mock->shouldReceive('check')->andReturnUsing(fn (string $phone, string $code) => $code === '123456');
            $mock->shouldReceive('send')->andReturn('sms');
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function page(?Listing $listing = null): string
    {
        return 'http://homes.soldly.test'.app(PublicListings::class)->path($listing ?? $this->listing);
    }

    /** @param array<string, mixed> $extra */
    private function offer(array $extra = [], ?Listing $listing = null): TestResponse
    {
        return $this->post($this->page($listing).'/offers', [
            'name' => 'Bea Buyer', 'email' => 'bea@buyer.test', 'phone' => '0412 345 678', 'code' => '123456', 'understood' => true,
            'price' => 1250000, 'deposit_percent' => 10, 'settlement_days' => 42,
            'conditions' => [['type' => 'finance', 'days' => 21, 'lender' => 'Westpac']],
            'buyer_names' => ['Bea Buyer', 'Ben Buyer'], 'conveyancer' => 'Harbour Conveyancing', 'message' => 'We love the garden.',
            ...$extra,
        ]);
    }

    public function test_a_buyer_makes_an_offer_with_a_verified_mobile_and_the_states_rules(): void
    {
        $ai = new FakeAiClient;
        $this->app->instance(AiClient::class, $ai);
        $this->get($this->page())->assertInertia(fn (AssertableInertia $p) => $p->where('listing.offers_open', true));
        $this->get($this->page().'/offer')->assertInertia(fn (AssertableInertia $p) => $p
            ->component('storefront/make-offer')
            ->where('closed', null)
            ->where('notices.state', fn (string $text) => str_contains($text, 'keep making offers until contracts are exchanged'))
            ->where('notices.transparency', 'Other buyers will not see your offer.'));
        $this->post($this->page().'/offer-code', ['phone' => '0412 345 678'])->assertSessionHas('inspection_code_sent', 'sms');

        $this->offer(['code' => '999999'])->assertSessionHasErrors('code');
        $this->offer(['understood' => false])->assertSessionHasErrors('understood');
        $offer = null;
        $this->offer()->assertRedirect()->assertSessionHas('status');
        $offer = Offer::query()->sole();
        $this->assertSame('submitted', $offer->status);
        $this->assertSame('seller', $offer->awaiting);
        $this->assertNotNull($offer->mobile_verified_at);
        $this->assertNull($offer->agency_id);
        $this->assertSame($this->seller->id, $offer->owner_user_id);
        $v = $offer->current;
        $this->assertNotNull($v);
        $this->assertSame(125000000, $v->price_cents);
        $this->assertSame('10.00', $v->deposit_percent);
        $this->assertSame('Subject to finance (21 days, Westpac)', $v->conditionsText());
        $this->assertSame(['Bea Buyer', 'Ben Buyer'], $v->buyer_names);

        $message = Message::query()->where('conversation_id', $offer->conversation_id)->sole();
        $this->assertSame($offer->id, $message->meta['offer_id']);
        $this->assertStringContainsString('Made an offer: $1,250,000 · deposit 10% · 42-day settlement · Subject to finance (21 days, Westpac)', $message->body);
        Notification::assertSentTo($this->seller, OfferReceived::class, fn (OfferReceived $n) => $n->what === 'new');
        Notification::assertSentOnDemand(OfferSentToBuyer::class);
        $this->assertSame(1, OutboxEvent::query()->where('event_type', 'offer.submitted')->count());

        // The AI assistant never answers an offer.
        $this->artisan('soldly:outbox:dispatch')->assertSuccessful();
        $this->assertSame([], $ai->calls);
        $this->assertSame(0, Message::query()->where('sender_kind', 'ai')->count());

        $this->get('/offers/'.$offer->token)->assertInertia(fn (AssertableInertia $p) => $p
            ->component('offer/show')->where('offer.label', 'Sent: waiting for the seller')->where('offer.current.price_text', '$1,250,000')->has('offer.versions', 1));
    }

    public function test_the_buyer_updates_and_withdraws_from_their_link(): void
    {
        $this->get('/offers/'.Str::random(40))->assertNotFound();
        $this->offer();
        $offer = Offer::query()->sole();

        $this->post('/offers/'.$offer->token, ['price' => 1300000, 'settlement_days' => 30])->assertSessionHas('status');
        $offer->refresh();
        $this->assertSame(2, $offer->current?->number);
        $this->assertSame('No conditions', $offer->current?->conditionsText());
        $this->assertSame(1, OutboxEvent::query()->where('event_type', 'offer.updated')->count());
        Notification::assertSentTo($this->seller, OfferReceived::class, fn (OfferReceived $n) => $n->what === 'updated');

        $this->post('/offers/'.$offer->token.'/withdraw')->assertSessionHas('status', 'Your offer has been withdrawn.');
        $this->assertSame('withdrawn', $offer->fresh()?->status);
        $this->post('/offers/'.$offer->token, ['price' => 1400000])->assertSessionHasErrors('offer');
        $this->get('/offers/'.$offer->token)->assertInertia(fn (AssertableInertia $p) => $p->where('offer.open', false)->has('offer.versions', 2));
    }

    public function test_listings_that_do_not_take_offers_say_why(): void
    {
        $auction = Listing::factory()->create(['seller_id' => $this->seller->id, 'agency_id' => null, 'status' => ListingStatus::Active, 'sale_method' => SaleMethod::Auction, 'state' => 'VIC']);
        $this->get($this->page($auction).'/offer')->assertInertia(fn (AssertableInertia $p) => $p->where('closed', 'This home is going to auction and the seller is not taking offers before it.'));
        $this->offer([], $auction)->assertSessionHasErrors('price');

        $this->actingAs($this->seller)->put("/seller/listings/{$auction->public_id}/offer-settings", ['accepting' => true, 'pre_auction' => true, 'closes_at' => null])->assertSessionHas('status');
        auth()->logout();
        $this->offer([], $auction)->assertRedirect();

        $rental = Listing::factory()->create(['seller_id' => $this->seller->id, 'agency_id' => null, 'status' => ListingStatus::Active, 'listing_type' => ListingType::Rental]);
        $this->get($this->page($rental).'/offer')->assertInertia(fn (AssertableInertia $p) => $p->where('closed', 'This home is for rent, so it does not take offers.'));

        ListingOfferSettings::for($this->listing->id)->fill(['accepting' => false])->save();
        $this->get($this->page())->assertInertia(fn (AssertableInertia $p) => $p->where('listing.offers_open', false));
        $this->offer()->assertSessionHasErrors('price');
    }

    public function test_tenders_keep_offers_sealed_until_they_close(): void
    {
        $this->listing->forceFill(['sale_method' => SaleMethod::Tender])->saveQuietly();
        ListingOfferSettings::for($this->listing->id)->fill(['closes_at' => now()->addDays(5)])->save();
        $this->get($this->page().'/offer')->assertInertia(fn (AssertableInertia $p) => $p->where('notices.sealed', 'Offers are sealed until Tuesday 15 December, 10:00am. The seller sees them after that.'));
        $this->offer();

        $this->assertStringContainsString('It is sealed until 15 Dec', (string) Message::query()->value('body'));
        $this->assertStringNotContainsString('1,250,000', (string) Message::query()->value('body'));
        $this->actingAs($this->seller)->get('/seller/offers')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('listings.0.count', 1)->where('listings.0.offers.0.terms', null)->whereNot('listings.0.sealed_until', null));

        Carbon::setTestNow(now()->addDays(6));
        $this->actingAs($this->seller)->get('/seller/offers')->assertInertia(fn (AssertableInertia $p) => $p->where('listings.0.offers.0.terms.price', 1250000));
    }

    public function test_the_full_room_follows_the_package_or_plan(): void
    {
        $this->offer();
        $this->actingAs($this->seller)->get('/seller/offers')->assertInertia(fn (AssertableInertia $p) => $p
            ->component('offers/index')->where('listings.0.room', true)->has('listings.0.offers', 1)->where('listings.0.offers.0.mobile_verified', true));

        $this->listing->forceFill(['seller_package_id' => SellerPackage::query()->where('slug', 'essentials')->value('id')])->saveQuietly();
        $this->actingAs($this->seller)->get('/seller/offers')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('listings.0.room', false)->where('listings.0.count', 1)->has('listings.0.offers', 0));

        foreach (['starter' => false, 'pro' => true] as $plan => $room) {
            $agency = Agency::factory()->create();
            $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
            AgencySubscription::query()->create(['agency_id' => $agency->id, 'agency_plan_id' => AgencyPlan::query()->where('slug', $plan)->value('id'), 'interval' => BillingInterval::Month, 'status' => SubscriptionStatus::Active]);
            Listing::factory()->create(['agency_id' => $agency->id, 'status' => ListingStatus::Active]);
            $this->actingAs($principal)->get('/agency/offers')->assertInertia(fn (AssertableInertia $p) => $p->where('listings.0.room', $room));
        }
    }

    public function test_offers_made_by_phone_are_recorded_and_confirmed_by_the_buyer(): void
    {
        $owner = Inbox::ownerFor($this->listing);
        $contact = app(Contacts::class)->match($owner, 'Cal Buyer', 'cal@buyer.test', '0499 111 222');
        $conversation = app(Inbox::class)->receive(app(Inbox::class)->conversationFor($owner, $contact, $this->listing), 'I would pay $1.2m', 'email');

        $this->actingAs($this->seller)->get('/seller/offers?conversation='.$conversation->id)->assertInertia(fn (AssertableInertia $p) => $p
            ->where('prefill.listing', $this->listing->public_id)->where('prefill.name', 'Cal Buyer')->where('prefill.email', 'cal@buyer.test'));
        $this->actingAs($this->seller)->post('/seller/offers', ['listing' => $this->listing->public_id, 'name' => 'Cal Buyer', 'email' => 'cal@buyer.test', 'price' => 1200000])
            ->assertSessionHas('status', 'Offer recorded. We have asked the buyer to confirm it.');
        $other = Listing::factory()->create(['seller_id' => User::factory()->create()->id, 'agency_id' => null, 'status' => ListingStatus::Active]);
        $this->actingAs($this->seller)->post('/seller/offers', ['listing' => $other->public_id, 'name' => 'X', 'email' => 'x@buyer.test', 'price' => 1000000])->assertNotFound();

        $offer = Offer::query()->sole();
        $this->assertSame('entered', $offer->source);
        $this->assertNull($offer->buyer_confirmed_at);
        $this->assertSame($conversation->id, $offer->conversation_id);
        $this->assertSame($this->seller->id, $offer->current?->made_by_user_id);
        Notification::assertSentOnDemand(OfferConfirmRequest::class);
        $this->assertStringContainsString('Offer entered by Kate Seller', (string) Message::query()->where('direction', 'note')->value('body'));

        auth()->logout();
        $this->get('/offers/'.$offer->token)->assertInertia(fn (AssertableInertia $p) => $p->where('offer.needs_confirming', true));
        $this->post('/offers/'.$offer->token.'/confirm')->assertSessionHas('status', 'Thanks. Your offer is confirmed.');
        $this->assertNotNull($offer->fresh()?->buyer_confirmed_at);
    }

    public function test_offers_expire_and_inspection_thanks_and_the_assistant_point_to_the_form(): void
    {
        $this->offer(['open_until' => now()->addDay()->setTimezone('Australia/Sydney')->format('Y-m-d H:i')]);
        Carbon::setTestNow(now()->addDays(2));
        $this->artisan('soldly:offers:expire')->expectsOutputToContain('Expired 1 offers.')->assertSuccessful();
        $this->assertSame('expired', Offer::query()->value('status'));

        $owner = Inbox::ownerFor($this->listing);
        $contact = app(Contacts::class)->match($owner, 'Dee Buyer', 'dee@buyer.test', '0412 000 111');
        $attendance = InspectionAttendance::query()->create(['listing_id' => $this->listing->id, 'contact_id' => $contact->id, 'method' => 'qr', 'feedback_token' => Str::random(40), 'checked_in_at' => now()]);
        $mail = (new AttendeeThanks($attendance, $this->listing->displayAddress(), app(PublicListings::class)->absoluteUrl($this->listing)))->toMail(new AnonymousNotifiable);
        $this->assertStringContainsString('/offer?a='.$attendance->feedback_token, implode(' ', [...$mail->introLines, ...$mail->outroLines]));
        $this->get($this->page().'/offer?a='.$attendance->feedback_token)->assertInertia(fn (AssertableInertia $p) => $p
            ->where('prefill.name', 'Dee Buyer')->where('prefill.email', 'dee@buyer.test')->where('prefill.phone', '0412000111'));

        $this->app->instance(AiClient::class, new FakeAiClient);
        $token = (string) $this->postJson($this->page().'/assistant', ['name' => 'Eve', 'email' => 'eve@buyer.test', 'message' => 'Would they accept an offer of $1.1m?'])->json('token');
        $this->assertStringContainsString('/offer', (string) Message::query()->where('sender_kind', 'ai')->latest('id')->value('body'));
        $this->assertNotSame('', $token);
        $this->assertSame(1, Conversation::query()->where('reply_token', $token)->count());
    }
}
