<?php

namespace Tests\Feature\Sre;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Agency\Notifications\SreFeedEnding;
use App\Domain\Agency\Subscriptions\AgencyBilling;
use App\Domain\Billing\Models\Order;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Seller\Credits\PackageCredits;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Sre\SreMembership;
use App\Domain\Sre\SreMemberships;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

/** Sprint 31.4: SRE costs on the seller's invoice; the website price follows the SRE feed. */
class SreCostsTest extends BillingTestCase
{
    private Agency $agency;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([AgencyPlanSeeder::class, SellerPackageSeeder::class]);
        Notification::fake();
        Storefront::query()->firstOrCreate(['is_house' => true], ['name' => 'SoldSolo Homes', 'slug' => 'house']);
        Suburb::query()->create(['name' => 'Manly', 'postcode' => '2095', 'state' => 'NSW', 'slug' => 'manly-nsw-2095']);
        $this->agency = Agency::factory()->create(['sre_feed' => true, 'stripe_customer_id' => 'cus_1']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
    }

    private function buy(string $slug = 'plus'): Order
    {
        return app(PackageCredits::class)->buy(User::factory()->create(), $slug, ['street_address' => '10 Bay Street', 'place' => 'Manly NSW 2095']);
    }

    public function test_the_sre_part_of_a_soldly_package_is_its_own_invoice_line(): void
    {
        SellerPackage::query()->whereNull('storefront_id')->where('slug', 'plus')->update(['includes_sre' => true]);
        $this->assertCount(1, $this->buy()->items); // no cost set yet: one line

        app(Settings::class)->set('sre.package_cost_cents', 19900);
        $order = $this->buy();
        $this->assertSame([[$order->total_cents - 19900, null], [19900, 'sre']], $order->items->map(fn ($i) => [$i->total_cents, $i->kind])->all());
        $this->assertSame($order->subtotal_cents, (int) $order->items->sum('total_cents')); // the seller pays the same

        SellerPackage::query()->whereNull('storefront_id')->where('slug', 'essentials')->update(['includes_sre' => false]);
        $this->assertCount(1, $this->buy('essentials')->items);

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->put('/admin/pricing/socialrealestate', ['agency_discount_percent' => 20, 'seller_discount_percent' => 15, 'package_cost' => 210])->assertRedirect();
        $this->actingAs($admin)->get('/admin/pricing')->assertInertia(fn (AssertableInertia $page) => $page->where('sre.package_cost_cents', 21000));
    }

    private function subscribe(): AgencySubscription
    {
        $plan = AgencyPlan::query()->where('slug', 'pro')->firstOrFail();

        return AgencySubscription::query()->create([
            'agency_id' => $this->agency->id, 'agency_plan_id' => $plan->id, 'interval' => BillingInterval::Month,
            'status' => SubscriptionStatus::Active, 'current_period_ends_at' => now()->addDays(10),
        ]);
    }

    public function test_turning_the_feed_off_ends_it_at_the_next_billing_date(): void
    {
        $this->subscribe();
        Http::fake(['api.stripe.com/*' => Http::response(['id' => 'x'])]);

        $this->actingAs($this->principal)->put('/agency/billing/sre-feed', ['sre_feed' => false])->assertSessionHas('status', 'sre-feed-off');
        $this->agency->refresh();
        $this->assertTrue($this->agency->sre_feed); // still on until the billing date
        $this->assertTrue($this->agency->sre_feed_off_at?->isSameDay(now()->addDays(10)));
        Notification::assertSentTo($this->principal, SreFeedEnding::class, fn (SreFeedEnding $n) => ! $n->lapsed);
        $this->actingAs($this->principal)->get('/agency/billing')->assertInertia(fn (AssertableInertia $page) => $page->whereNot('sre_feed_off_at', null));

        // Turned back on before it ended: nothing changes.
        $this->actingAs($this->principal)->put('/agency/billing/sre-feed', ['sre_feed' => true]);
        $this->assertNull($this->agency->refresh()->sre_feed_off_at);

        // Off again, and the date passes.
        app(AgencyBilling::class)->setSreFeed($this->agency->refresh(), false);
        $this->travel(11)->days();
        $this->assertSame(1, app(AgencyBilling::class)->endSreFeeds());
        $this->agency->refresh();
        $this->assertFalse($this->agency->sre_feed);
        $this->assertNull($this->agency->sre_feed_off_at);
    }

    public function test_without_a_paid_period_the_feed_stops_now(): void
    {
        app(AgencyBilling::class)->setSreFeed($this->agency, false);
        $this->assertFalse($this->agency->refresh()->sre_feed);
        Notification::assertNothingSent();
    }

    public function test_a_lapsed_sre_account_ends_the_feed_at_the_billing_date(): void
    {
        $this->subscribe();
        Http::fake(['api.stripe.com/*' => Http::response(['id' => 'x']), '*' => Http::response([])]);
        $membership = SreMembership::query()->create(['agency_id' => $this->agency->id, 'account_id' => 'sre_1', 'paid' => true, 'plan_status' => 'active']);

        app(SreMemberships::class)->applyPlan($membership, ['plan' => ['paid' => false, 'status' => 'cancelled']]);

        $this->assertNotNull($this->agency->refresh()->sre_feed_off_at);
        Notification::assertSentTo($this->principal, SreFeedEnding::class, fn (SreFeedEnding $n) => $n->lapsed);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), '/subscription_items'));
    }
}
