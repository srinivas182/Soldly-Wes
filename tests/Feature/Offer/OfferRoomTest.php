<?php

namespace Tests\Feature\Offer;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingStatusChanges;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Offer\Models\ListingOfferSettings;
use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\Models\OfferResponse;
use App\Domain\Offer\Notifications\OfferForVendor;
use App\Domain\Offer\Notifications\OfferReceived;
use App\Domain\Offer\Notifications\OfferRoundClosed;
use App\Domain\Offer\Notifications\OfferSentToBuyer;
use App\Domain\Offer\Notifications\VendorMessage;
use App\Domain\Offer\Offers;
use App\Domain\Offer\OfferTerms;
use App\Domain\Shared\Audit\AuditLog;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class OfferRoomTest extends TestCase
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
        $this->listing = $this->privateListing(['state' => 'QLD']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, mixed> $extra */
    private function privateListing(array $extra = []): Listing
    {
        return Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'listed_at' => now()->subDays(3),
            'sale_method' => SaleMethod::PrivateTreaty, 'price_min' => 900000, 'price_max' => 990000, 'seller_package_id' => SellerPackage::query()->where('slug', 'plus')->value('id'), ...$extra]);
    }

    /** @param array<string, mixed> $terms */
    private function offer(string $name, int $price, array $terms = [], ?Listing $listing = null, string $source = 'web'): Offer
    {
        $email = strtolower(str_replace(' ', '.', $name)).'@buyer.test';

        return app(Offers::class)->submit($listing ?? $this->listing, OfferTerms::from(['price' => $price, ...$terms]), ['name' => $name, 'email' => $email, 'phone' => '04'.random_int(10000000, 99999999)], $source, $source === 'entered' ? $this->seller : null, $source === 'web');
    }

    private function dispatch(): void
    {
        $this->artisan('soldly:outbox:dispatch')->assertSuccessful();
    }

    private function buyerTold(Offer $offer, string $what, ?string $note = null): void
    {
        Notification::assertSentOnDemand(OfferSentToBuyer::class, fn (OfferSentToBuyer $n) => $n->offer->is($offer) && $n->what === $what && ($note === null || str_contains((string) $n->note, $note)));
    }

    public function test_the_seller_compares_counters_and_the_buyer_accepts(): void
    {
        $bea = $this->offer('Bea Buyer', 1250000, ['conditions' => [['type' => 'finance', 'days' => 21]], 'settlement_days' => 42]);
        $cal = $this->offer('Cal Buyer', 1210000, ['settlement_days' => 30]);

        $this->actingAs($this->seller)->get("/seller/offers/{$this->listing->public_id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->component('offers/room')
            ->where('summary', '2 open offers. Highest: $1,250,000, subject to finance (21 days), 42-day settlement. Fewest conditions: $1,210,000, unconditional, 30-day settlement.')
            ->has('offers', 2)->where('offers.0.conditions_count', 1)->where('offers.1.mobile_verified', true));

        $this->actingAs($this->seller)->post("/seller/offer-counters/{$bea->id}", ['price' => 1280000, 'settlement_days' => 42])->assertSessionHas('status');
        $bea->refresh();
        $this->assertSame('countered', $bea->status);
        $this->assertSame('buyer', $bea->awaiting);
        $this->assertSame('seller', $bea->current?->made_by);
        $this->buyerTold($bea, 'countered', '$1,280,000');
        $this->actingAs($this->seller)->post("/seller/offer-responses/{$bea->id}", ['action' => 'accept'])->assertSessionHasErrors('offer');

        auth()->logout();
        $this->get("/offers/{$bea->token}")->assertInertia(fn (AssertableInertia $p) => $p->where('offer.counter', true)->where('offer.current.price', 1280000));
        $this->post("/offers/{$bea->token}/accept")->assertSessionHas('status');

        $this->assertSame('accepted', $bea->fresh()?->status);
        $this->assertSame(ListingStatus::UnderOffer, $this->listing->fresh()?->status);
        Notification::assertSentTo($this->seller, OfferReceived::class, fn (OfferReceived $n) => $n->what === 'accepted');
        $this->assertNotNull($cal->fresh()?->deferred_at);
        $this->assertSame('submitted', $cal->fresh()?->status);
        $this->buyerTold($cal, 'lapsed', 'stays with them as a backup');
        $this->get("/offers/{$cal->token}")->assertInertia(fn (AssertableInertia $p) => $p->where('offer.backup', true));
        $this->assertSame(['counter', 'accept'], OfferResponse::query()->where('offer_id', $bea->id)->orderBy('id')->pluck('action')->all());

        // The sale falls through: back on the market, other buyers told.
        $this->actingAs($this->seller)->post("/seller/offer-fell-through/{$bea->id}", ['reason' => 'Finance declined', 'tell_others' => true])->assertSessionHas('status');
        $this->assertSame('fell_through', $bea->fresh()?->status);
        $this->assertSame(ListingStatus::Active, $this->listing->fresh()?->status);
        $this->assertNull($cal->fresh()?->deferred_at);
        $this->buyerTold($cal, 'new_offer', 'fallen through');

        // The register keeps it all.
        $pdf = $this->actingAs($this->seller)->get("/seller/offers/{$this->listing->public_id}/register.pdf")->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $text = $this->pdfText((string) $pdf->getContent());
        $this->assertStringContainsString('(Offers register) Tj', $text);
        $this->assertStringContainsString('Fell through by Kate Seller: Finance declined', $text);
    }

    public function test_declining_and_the_buyer_declining_a_counter(): void
    {
        $bea = $this->offer('Bea Buyer', 950000);
        $this->actingAs($this->seller)->post("/seller/offer-responses/{$bea->id}", ['action' => 'decline', 'reason' => 'Too low for us'])->assertSessionHas('status', 'Offer declined. The buyer has been told.');
        $this->buyerTold($bea, 'declined', 'Too low for us');
        $this->assertNull(ListingOfferSettings::for($this->listing->id)->price_update_due_at); // QLD: no rule

        $cal = $this->offer('Cal Buyer', 1000000);
        $this->actingAs($this->seller)->post("/seller/offer-counters/{$cal->id}", ['price' => 1100000]);
        auth()->logout();
        $this->post("/offers/{$cal->token}/decline")->assertSessionHas('status');
        $this->assertSame('declined', $cal->fresh()?->status);
        Notification::assertSentTo($this->seller, OfferReceived::class, fn (OfferReceived $n) => $n->what === 'declined');

        $this->actingAs($this->seller)->post("/seller/offer-responses/{$bea->id}", ['action' => 'defer'])->assertSessionHasErrors('offer');
    }

    public function test_victoria_requires_the_price_to_rise_after_a_rejected_written_offer(): void
    {
        [$agency, $principal] = $this->agency('pro');
        $listing = Listing::factory()->create(['agency_id' => $agency->id, 'status' => ListingStatus::Active, 'state' => 'VIC', 'price_min' => 900000, 'price_max' => 950000, 'price_display' => '$900,000 - $950,000']);
        $offer = $this->offer('Bea Buyer', 960000, [], $listing);

        $this->actingAs($principal)->post("/agency/offer-responses/{$offer->id}", ['action' => 'decline'])
            ->assertSessionHas('status', 'In Victoria the advertised price cannot be lower than a written offer the seller has rejected. Update the price to at least $960,000 within one business day.');
        $settings = ListingOfferSettings::for($listing->id);
        $this->assertSame(96000000, $settings->price_update_cents);
        $this->assertSame('2026-12-11', $settings->price_update_due_at?->setTimezone('Australia/Sydney')->toDateString());
        $this->actingAs($principal)->get("/agency/offers/{$listing->public_id}")->assertInertia(fn (AssertableInertia $p) => $p->where('settings.price_update.price', 960000)->where('settings.price_update.required', true));

        $this->actingAs($principal)->put("/agency/offers/{$listing->public_id}/price", ['price_min' => 950000, 'price_display' => '$950,000'])->assertSessionHasErrors('price_min');
        $this->actingAs($principal)->put("/agency/offers/{$listing->public_id}/price", ['price_min' => 960000, 'price_max' => 1100000, 'price_display' => 'x'])->assertSessionHasErrors('price_max');
        $this->actingAs($principal)->put("/agency/offers/{$listing->public_id}/price", ['price_min' => 960000, 'price_max' => 1050000, 'price_display' => '$960,000 - $1,050,000'])->assertSessionHas('status');
        $this->assertSame(960000, $listing->fresh()?->price_min);
        $this->assertNull(ListingOfferSettings::for($listing->id)->price_update_due_at);
    }

    public function test_best_and_final_with_sealed_offers(): void
    {
        $bea = $this->offer('Bea Buyer', 1200000);
        $cal = $this->offer('Cal Buyer', 1150000);
        $deadline = now()->addDays(2)->setTimezone('Australia/Sydney')->format('Y-m-d H:i');
        $this->actingAs($this->seller)->post("/seller/offers/{$this->listing->public_id}/round", ['deadline' => now()->addMinutes(30)->format('Y-m-d H:i'), 'sealed' => true])->assertSessionHasErrors('deadline');
        $this->actingAs($this->seller)->post("/seller/offers/{$this->listing->public_id}/round", ['deadline' => $deadline, 'sealed' => true, 'message' => 'Please include your settlement.'])->assertSessionHas('status');
        $this->buyerTold($bea, 'best_and_final', 'Please include your settlement.');
        $this->buyerTold($cal, 'best_and_final');

        $this->actingAs($this->seller)->get("/seller/offers/{$this->listing->public_id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->whereNot('sealed_until', null)->where('summary', null)->where('offers.0.terms', null)->where('round.running', true));
        $this->actingAs($this->seller)->post("/seller/offer-responses/{$bea->id}", ['action' => 'accept'])->assertSessionHasErrors('offer');

        auth()->logout();
        $this->post("/offers/{$bea->token}/final")->assertSessionHas('status');
        $this->post("/offers/{$cal->token}", ['price' => 1260000])->assertSessionHas('status');
        $this->assertNotNull($bea->fresh()?->final_confirmed_at);
        $this->assertNotNull($cal->fresh()?->final_confirmed_at);

        Carbon::setTestNow(now()->addDays(3));
        $this->artisan('soldly:offers:expire')->expectsOutputToContain('Closed 1 best-and-final rounds.')->assertSuccessful();
        Notification::assertSentTo($this->seller, OfferRoundClosed::class, fn (OfferRoundClosed $n) => $n->offers === 2);
        $this->actingAs($this->seller)->get("/seller/offers/{$this->listing->public_id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('sealed_until', null)->where('offers.0.final_confirmed', true)->where('summary', fn (string $s) => str_contains($s, 'Highest: $1,260,000')));
    }

    public function test_buyers_see_only_what_the_seller_chose_and_are_told_of_changes(): void
    {
        $bea = $this->offer('Bea Buyer', 1200000);
        $cal = $this->offer('Cal Buyer', 1150000);
        $this->offer('Dan Buyer', 1500000, [], null, 'entered'); // not confirmed: never counts
        $this->get("/offers/{$cal->token}")->assertInertia(fn (AssertableInertia $p) => $p->where('offer.standing', null));

        $this->actingAs($this->seller)->put("/seller/offers/{$this->listing->public_id}/room-settings", ['transparency' => 'rank', 'notify_earlier' => true])->assertSessionHas('status');
        $this->buyerTold($bea, 'lapsed', 'whether their offer is currently the highest');
        $this->assertSame(1, AuditLog::query()->where('event', 'offers.transparency_changed')->count());
        auth()->logout();
        $this->get("/offers/{$bea->token}")->assertInertia(fn (AssertableInertia $p) => $p->where('offer.standing', 'Your offer is currently the highest.'));
        $this->get("/offers/{$cal->token}")->assertInertia(fn (AssertableInertia $p) => $p->where('offer.standing', 'Your offer is not currently the highest.'));

        $this->actingAs($this->seller)->put("/seller/offers/{$this->listing->public_id}/room-settings", ['transparency' => 'highest', 'notify_earlier' => true]);
        auth()->logout();
        $this->get("/offers/{$cal->token}")->assertInertia(fn (AssertableInertia $p) => $p->where('offer.standing', 'The highest offer is currently: $1,200,000.'));
    }

    public function test_earlier_buyers_hear_about_new_offers_as_nsw_requires(): void
    {
        [$agency, $principal] = $this->agency('pro');
        $listing = Listing::factory()->create(['agency_id' => $agency->id, 'status' => ListingStatus::Active, 'state' => 'NSW']);
        ListingOfferSettings::for($listing->id)->fill(['notify_earlier' => false])->save();
        $bea = $this->offer('Bea Buyer', 1200000, [], $listing);
        $this->offer('Cal Buyer', 1250000, [], $listing);
        $this->dispatch();
        $this->buyerTold($bea, 'new_offer', 'You can make further offers until contracts are exchanged.');
        $this->actingAs($principal)->get("/agency/offers/{$listing->public_id}")->assertInertia(fn (AssertableInertia $p) => $p->where('settings.notify_required', true));

        // A private seller elsewhere who switched it off: nobody is told.
        Notification::fake();
        ListingOfferSettings::for($this->listing->id)->fill(['notify_earlier' => false])->save();
        $this->offer('Eve Buyer', 1000000);
        $this->offer('Fay Buyer', 1100000);
        $this->dispatch();
        Notification::assertNotSentTo(new AnonymousNotifiable, OfferSentToBuyer::class, fn (OfferSentToBuyer $n) => $n->what === 'new_offer');
        Notification::assertSentOnDemandTimes(OfferSentToBuyer::class, 2); // their own copies only
    }

    public function test_the_vendor_sees_every_offer_and_answers_when_allowed(): void
    {
        [$agency, $principal] = $this->agency('network');
        $agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $listing = Listing::factory()->create(['agency_id' => $agency->id, 'lead_agent_id' => $agent->id, 'status' => ListingStatus::Active, 'state' => 'VIC', 'sale_method' => SaleMethod::Auction]);
        ListingOfferSettings::for($listing->id)->fill(['pre_auction' => true])->save();

        $this->actingAs($agent)->put("/agent/offers/{$listing->public_id}/vendor", ['name' => 'Vic Vendor', 'email' => 'vic@vendor.test', 'mode' => 'agent_responds', 'below' => 800000])->assertSessionHas('status');
        Notification::assertSentOnDemand(OfferForVendor::class, fn (OfferForVendor $n) => $n->offer === null);
        $token = (string) ListingOfferSettings::for($listing->id)->vendor_token;

        $low = $this->offer('Low Buyer', 700000, [], $listing);
        $bea = $this->offer('Bea Buyer', 1000000, [], $listing);
        $this->dispatch();
        Notification::assertSentOnDemand(OfferForVendor::class, fn (OfferForVendor $n) => $n->offer?->is($bea) === true);
        Notification::assertNotSentTo(new AnonymousNotifiable, OfferForVendor::class, fn (OfferForVendor $n) => $n->offer?->is($low) === true);

        auth()->logout();
        $this->get("/vendor-offers/{$token}")->assertInertia(fn (AssertableInertia $p) => $p
            ->component('offer/vendor')->where('responds', false)->has('offers', 1)->where('offers.0.buyer', 'Bea')->where('instructions.1', 'You asked not to be told about offers below $800,000.'));
        $this->post("/vendor-offers/{$token}/offers/{$bea->id}", ['action' => 'accept'])->assertForbidden();
        $this->post("/vendor-offers/{$token}/message", ['message' => 'Counter at $1.05m please'])->assertSessionHas('status', 'Sent to your agent.');
        Notification::assertSentTo($agent, VendorMessage::class, fn (VendorMessage $n) => $n->text === 'Counter at $1.05m please');

        $this->actingAs($agent)->put("/agent/offers/{$listing->public_id}/vendor", ['name' => 'Vic Vendor', 'email' => 'vic@vendor.test', 'mode' => 'vendor_responds', 'not_pre_auction' => true])->assertSessionHasErrors('how');
        $this->actingAs($agent)->put("/agent/offers/{$listing->public_id}/vendor", ['name' => 'Vic Vendor', 'email' => 'vic@vendor.test', 'mode' => 'vendor_responds', 'not_pre_auction' => false]);
        $this->assertSame($token, ListingOfferSettings::for($listing->id)->vendor_token); // same vendor, same link
        auth()->logout();
        $this->post("/vendor-offers/{$token}/offers/{$bea->id}", ['action' => 'accept'])->assertSessionHas('status');
        $this->assertSame('accepted', $bea->fresh()?->status);
        $this->assertSame('vendor', OfferResponse::query()->where('offer_id', $bea->id)->value('role'));
        Notification::assertSentTo($agent, VendorMessage::class, fn (VendorMessage $n) => str_contains($n->text, 'accepted the offer from Bea Buyer'));
        $this->get('/vendor-offers/'.str_repeat('x', 40))->assertNotFound();
    }

    public function test_open_offers_lapse_when_the_home_sells_and_the_room_follows_the_plan(): void
    {
        $bea = $this->offer('Bea Buyer', 1200000);
        app(ListingStatusChanges::class)->change($this->listing->fresh() ?? $this->listing, 'sold', $this->seller);
        $this->dispatch();
        $this->assertSame('lapsed', $bea->fresh()?->status);
        $this->buyerTold($bea, 'lapsed', 'has sold');

        $basic = $this->privateListing(['seller_package_id' => SellerPackage::query()->where('slug', 'essentials')->value('id')]);
        $offer = $this->offer('Cal Buyer', 1000000, [], $basic);
        $this->actingAs($this->seller)->get("/seller/offers/{$basic->public_id}")->assertRedirect('/seller/offers');
        $this->actingAs($this->seller)->post("/seller/offer-responses/{$offer->id}", ['action' => 'accept'])->assertNotFound();
        $other = User::factory()->create();
        Listing::factory()->create(['agency_id' => null, 'seller_id' => $other->id, 'status' => ListingStatus::Active]);
        $this->actingAs($other)->get("/seller/offers/{$this->listing->public_id}")->assertNotFound();
    }

    /**
     * @return array{0: Agency, 1: User}
     */
    private function agency(string $plan): array
    {
        $agency = Agency::factory()->create();
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        AgencySubscription::query()->create(['agency_id' => $agency->id, 'agency_plan_id' => AgencyPlan::query()->where('slug', $plan)->value('id'), 'interval' => BillingInterval::Month, 'status' => SubscriptionStatus::Active]);

        return [$agency, $principal];
    }

    private function pdfText(string $pdf): string
    {
        preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $m);
        $text = '';
        foreach ($m[1] as $stream) {
            $plain = @gzuncompress($stream);
            $text .= $plain !== false ? $plain : '';
        }

        return $text;
    }
}
