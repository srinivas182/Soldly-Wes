<?php

namespace Tests\Feature\Seller;

use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Payments;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Identity\Area;
use App\Domain\Identity\AreaResolver;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Seller\Credits\Notifications\PackageGiveAnswered;
use App\Domain\Seller\Credits\Notifications\PackageGiven;
use App\Domain\Seller\Credits\PackageCredit;
use App\Domain\Seller\Credits\PackageCredits;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

/** Sprint 30.3: packages bought for a named property, used once, or given to any agent. */
class PackageCreditsTest extends BillingTestCase
{
    private User $seller;

    private Agency $agency;

    private AgentProfile $agent;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->seed(SellerPackageSeeder::class);
        Notification::fake();
        Storefront::query()->firstOrCreate(['is_house' => true], ['name' => 'SoldSolo Homes', 'slug' => 'house']);
        Suburb::query()->create(['name' => 'Manly', 'postcode' => '2095', 'state' => 'NSW', 'slug' => 'manly-nsw-2095']);
        SellerPackage::query()->whereNull('storefront_id')->where('slug', 'plus')->update(['includes_sre' => true]);

        $this->seller = User::factory()->create(['name' => 'Sam Seller']);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'status' => AgencyStatus::Active]);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour Realty', 'slug' => 'harbour', 'show_on_main_site' => true]);
        $user = User::factory()->create(['name' => 'Alex Agent']);
        $this->agency->memberships()->create(['user_id' => $user->id, 'role' => 'agent', 'status' => 'active', 'joined_at' => now()]);
        $this->agent = AgentProfile::query()->withoutGlobalScopes()->create([
            'agency_id' => $this->agency->id, 'user_id' => $user->id, 'slug' => 'alex-'.$user->id, 'title' => 'Sales agent', 'show_on_storefront' => true,
        ]);
    }

    private function credits(): PackageCredits
    {
        return app(PackageCredits::class);
    }

    /** A paid credit for 10 Bay Street, Manly. */
    private function bought(?User $buyer = null, ?Agency $for = null): PackageCredit
    {
        $order = $this->credits()->buy($buyer ?? $this->seller, 'plus', ['street_address' => '10 Bay Street', 'place' => 'Manly NSW 2095'], null, $for);
        app(Payments::class)->markPaid($order, 'pi_'.$order->id, 'card');

        return PackageCredit::query()->where('order_id', $order->id)->sole();
    }

    public function test_buying_for_an_address_creates_an_order_and_a_credit_once_paid(): void
    {
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_pkg'])]);

        $this->actingAs($this->seller)->withHeader('X-Inertia', 'true')->post('/packages/buy', [
            'package' => 'plus', 'street_address' => '10 Bay Street', 'place' => 'Manly NSW 2095',
        ])->assertStatus(409)->assertHeader('X-Inertia-Location', 'https://checkout.stripe.com/c/pay/cs_pkg');

        $order = Order::query()->sole();
        $this->assertNull($order->listing_id);
        $this->assertSame(142450, $order->total_cents); // $1,295 + GST (Sprint 38.6)
        $this->assertNull($order->stripe_account); // paid to Soldly
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/checkout/sessions') && ! $r->hasHeader('Stripe-Account'));
        $credit = PackageCredit::query()->sole();
        $this->assertSame(PackageCredit::PENDING, $credit->status);
        $this->assertSame('10 Bay Street, Manly NSW 2095', $credit->address());
        $this->assertTrue($credit->includes_sre);
        $this->assertFalse(app(AreaResolver::class)->canUse($this->seller, Area::Seller));

        app(Payments::class)->markPaid($order, 'pi_1', 'card');

        $credit->refresh();
        $this->assertSame(PackageCredit::AVAILABLE, $credit->status);
        $this->assertTrue($credit->expires_at->between(now()->addMonths(12)->subMinute(), now()->addMonths(12)->addMinute()));
        $this->assertTrue(app(AreaResolver::class)->canUse($this->seller, Area::Seller));
    }

    public function test_buying_needs_a_known_suburb_and_one_of_soldlys_packages(): void
    {
        $this->actingAs($this->seller)->post('/packages/buy', ['package' => 'plus', 'street_address' => '10 Bay Street', 'place' => 'Nowhere'])
            ->assertSessionHasErrors(['place']);
        $this->actingAs($this->seller)->post('/packages/buy', ['package' => 'photography', 'street_address' => '10 Bay Street', 'place' => 'Manly NSW 2095'])
            ->assertSessionHasErrors(['package']);
        $this->actingAs($this->seller)->post('/packages/buy', ['package' => 'free', 'street_address' => '10 Bay Street', 'place' => 'Manly NSW 2095'])
            ->assertSessionHasErrors(['package']);
        $this->assertSame(0, PackageCredit::query()->count());
    }

    public function test_guests_sign_in_first(): void
    {
        $this->get('/packages/buy?package=plus')->assertRedirect('/login');
    }

    public function test_the_seller_lists_the_property_with_the_credit_once(): void
    {
        $credit = $this->bought();

        $this->actingAs($this->seller)->post("/packages/{$credit->public_id}/use")->assertRedirectContains('/seller/listings/');

        $listing = Listing::acrossAgencies()->sole();
        $this->assertSame($this->seller->id, $listing->seller_id);
        $this->assertNull($listing->agency_id);
        $this->assertSame('10', $listing->street_number);
        $this->assertSame('Bay Street', $listing->street_name);
        $this->assertSame($credit->seller_package_id, $listing->seller_package_id);
        $this->assertNotNull($listing->package_paid_at);
        $this->assertSame(PackageCredit::USED, $credit->refresh()->status);
        $this->assertSame($listing->id, Order::query()->sole()->listing_id);

        $this->actingAs($this->seller)->post("/packages/{$credit->public_id}/use")->assertSessionHasErrors(['credit' => 'This package has already been used.']);
        $this->assertSame(1, Listing::acrossAgencies()->count());
    }

    public function test_nobody_else_can_use_a_credit(): void
    {
        $credit = $this->bought();

        $this->actingAs(User::factory()->create())->post("/packages/{$credit->public_id}/use")->assertNotFound();
        $this->assertSame(PackageCredit::AVAILABLE, $credit->refresh()->status);
    }

    public function test_giving_to_an_agent_who_accepts_lists_it_under_their_agency(): void
    {
        $credit = $this->bought();

        $this->actingAs($this->seller)->getJson("/packages/{$credit->public_id}/agents?name=alex")->assertOk()->assertJsonPath('data.0.id', $this->agent->id);
        $this->actingAs($this->seller)->post("/packages/{$credit->public_id}/give", ['agent' => $this->agent->id])->assertSessionHas('status', 'package-given');

        $credit->refresh();
        $this->assertSame(PackageCredit::OFFERED, $credit->status);
        $this->assertSame($this->agency->id, $credit->offered_agency_id);
        Notification::assertSentTo($this->agent->user, PackageGiven::class);

        $this->actingAs($this->agent->user)->get('/packages')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('platform/packages')
            ->where('offered.0.seller', 'Sam Seller')
            ->where('offered.0.agency', 'Harbour Realty'));

        $this->actingAs($this->agent->user)->post("/packages/{$credit->public_id}/accept")->assertRedirectContains('/agent/listings/');

        $listing = Listing::acrossAgencies()->sole();
        $this->assertSame($this->agency->id, $listing->agency_id);
        $this->assertSame($this->agent->user_id, $listing->lead_agent_id);
        $this->assertSame($this->seller->id, $listing->seller_id);
        $this->assertNotNull($listing->package_paid_at);
        Notification::assertSentTo($this->seller, PackageGiveAnswered::class, fn (PackageGiveAnswered $n) => $n->answer === 'accepted');
    }

    public function test_a_declined_or_unanswered_package_goes_back_to_the_seller(): void
    {
        $credit = $this->bought();
        $this->credits()->give($credit, $this->seller, $this->agent);

        $this->actingAs($this->agent->user)->post("/packages/{$credit->public_id}/decline")->assertSessionHas('status', 'package-declined');
        $this->assertSame(PackageCredit::AVAILABLE, $credit->refresh()->status);
        $this->assertNull($credit->offered_user_id);
        Notification::assertSentTo($this->seller, PackageGiveAnswered::class, fn (PackageGiveAnswered $n) => $n->answer === 'declined' && $n->agentName === 'Alex Agent');

        $this->credits()->give($credit->refresh(), $this->seller, $this->agent);
        $this->travel(PackageCredits::OFFER_DAYS + 1)->days();
        $this->assertSame(['offers' => 1, 'expired' => 0], $this->credits()->tick());
        $this->assertSame(PackageCredit::AVAILABLE, $credit->refresh()->status);
        Notification::assertSentTo($this->seller, PackageGiveAnswered::class, fn (PackageGiveAnswered $n) => $n->answer === 'expired');

        // The agent can't accept once it's back with the seller.
        $this->actingAs($this->agent->user)->post("/packages/{$credit->public_id}/accept")->assertSessionHasErrors(['credit']);
    }

    public function test_the_seller_can_take_back_an_offer_and_unused_credits_lapse_after_a_year(): void
    {
        $credit = $this->bought();
        $this->credits()->give($credit, $this->seller, $this->agent);

        $this->actingAs($this->seller)->post("/packages/{$credit->public_id}/take-back")->assertSessionHas('status', 'package-taken-back');
        $this->assertSame(PackageCredit::AVAILABLE, $credit->refresh()->status);

        $this->travel(13)->months();
        $this->assertSame(['offers' => 0, 'expired' => 1], $this->credits()->tick());
        $this->assertSame(PackageCredit::EXPIRED, $credit->refresh()->status);
    }

    public function test_an_agent_buys_upfront_for_their_agency_and_launches_the_listing(): void
    {
        $agent = $this->agent->user;
        $this->actingAs($agent)->get('/packages/buy')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('platform/package-buy')
            ->where('agencies.0.name', 'Harbour Realty'));

        $credit = $this->bought($agent, $this->agency);
        $this->assertTrue($credit->boughtByAgent());
        $this->assertSame($this->agency->legal_name, Order::query()->sole()->buyer_name);

        // An agent's package stays with their agency.
        try {
            $this->credits()->give($credit, $agent, $this->agent);
            $this->fail('An agent-bought package was given away.');
        } catch (ValidationException $e) {
            $this->assertSame('Packages bought by an agent stay with their agency.', $e->errors()['credit'][0]);
        }

        $this->actingAs($agent)->post("/packages/{$credit->public_id}/use")->assertRedirectContains('/agent/listings/');
        $listing = Listing::acrossAgencies()->sole();
        $this->assertSame($this->agency->id, $listing->agency_id);
        $this->assertSame($agent->id, $listing->lead_agent_id);
        $this->assertNull($listing->seller_id);
    }

    public function test_only_agents_of_an_agency_can_buy_for_it(): void
    {
        $this->actingAs($this->seller)->post('/packages/buy', [
            'package' => 'plus', 'street_address' => '10 Bay Street', 'place' => 'Manly NSW 2095', 'agency' => $this->agency->id,
        ])->assertSessionHasErrors(['agency']);
    }

    public function test_a_full_refund_cancels_an_unused_credit(): void
    {
        Http::fake(['api.stripe.com/v1/refunds' => Http::response(['id' => 're_1', 'status' => 'succeeded'])]);
        $credit = $this->bought();

        app(Payments::class)->refund(Order::query()->sole(), null, 'Changed my mind', null);

        $this->assertSame(PackageCredit::REFUNDED, $credit->refresh()->status);
        $this->actingAs($this->seller)->post("/packages/{$credit->public_id}/use")->assertSessionHasErrors(['credit' => 'This package was refunded.']);
    }

    public function test_the_prices_page_sends_paid_packages_to_buy_for_a_property(): void
    {
        $this->get('/packages')->assertRedirect('/login');
        $this->actingAs($this->seller)->get('/packages')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('platform/packages')
            ->where('canBuy', true)
            ->has('mine', 0));
    }
}
