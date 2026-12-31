<?php

namespace Tests\Feature\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

/** Sprint 15C.5: running packages is easier: preview, starters, duplicate, order, sales. */
class EasierPackagesTest extends BillingTestCase
{
    private Storefront $storefront;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        $agency = Agency::factory()->create(['private_selling_enabled' => true]);
        $this->storefront = Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'Geelong Sell', 'slug' => 'geelong']);
        $this->principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
    }

    public function test_the_preview_shows_the_card_as_sellers_see_it_without_saving(): void
    {
        $this->actingAs($this->principal)->postJson('/agency/packages/preview', [
            'name' => 'Helping hand', 'summary' => 'We help', 'price' => '2495', 'billing_note' => 'Until sold', 'features' => [],
            'service_level' => 'assisted', 'agent_jobs' => ['open_homes'], 'success_fee_kind' => 'fixed', 'success_fee' => '1500',
        ])->assertOk()
            ->assertJsonPath('package.name', 'Helping hand')
            ->assertJsonPath('package.included', ['Your agent hosts the open homes', 'Plus $1,500 success fee when your home sells']);
        $this->assertSame(0, SellerPackage::query()->where('storefront_id', $this->storefront->id)->count()); // nothing saved (HQ's own add-ons exist from migrations)
        $this->postJson('/agency/packages/preview', ['name' => '', 'features' => []])->assertUnprocessable();
    }

    public function test_starters_and_copies_start_hidden_and_the_order_is_saved(): void
    {
        $this->actingAs($this->principal);
        foreach (['diy', 'assisted', 'full'] as $level) {
            $this->post('/agency/packages/starters', ['level' => $level])->assertSessionHas('status', 'starter-added');
        }
        $this->post('/agency/packages/starters', ['level' => 'nope'])->assertSessionHasErrors('level');
        $own = $this->storefront->ownPackages()->orderBy('id')->get();
        // PACK-01 (19 Dec 2026): the page is told which package was added, so it opens it for editing.
        $this->post('/agency/packages/starters', ['level' => 'assisted'])->assertSessionHas('flash_id', $this->storefront->ownPackages()->max('id'));
        $this->storefront->ownPackages()->whereKey($this->storefront->ownPackages()->max('id'))->delete();
        $this->assertSame(['List it yourself', 'Helping hand', 'Full service'], $own->pluck('name')->all());
        $this->assertSame([false, false, false], $own->pluck('active')->all());
        $this->assertSame('full', $own[2]->service_level);
        $this->assertSame('percent', $own[2]->success_fee_kind);

        $this->post("/agency/packages/{$own[1]->id}/duplicate")->assertSessionHas('status', 'package-duplicated');
        $copy = $this->storefront->ownPackages()->where('name', 'Helping hand (copy)')->sole();
        $this->assertSame($own[1]->agent_jobs, $copy->agent_jobs);
        $this->assertNotSame($own[1]->slug, $copy->slug);

        $other = SellerPackage::query()->create(['slug' => 'hq', 'name' => 'HQ', 'summary' => 'x', 'price_cents' => 1, 'billing_note' => 'x', 'features' => ['a'], 'sort_order' => 5]);
        $this->put('/agency/packages/order', ['ids' => [$own[2]->id, $other->id, $own[0]->id, $own[1]->id]])->assertRedirect();
        $this->assertSame([10, 20, 30], [$own[2]->fresh()->sort_order, $own[0]->fresh()->sort_order, $own[1]->fresh()->sort_order]);
        $this->assertSame(5, $other->fresh()->sort_order); // not the agency's: untouched
        $this->post("/agency/packages/{$other->id}/duplicate")->assertNotFound();
    }

    public function test_the_page_shows_what_sold_this_month_and_typed_lines_are_optional(): void
    {
        $this->actingAs($this->principal)->post('/agency/packages', ['name' => 'Jobs only', 'summary' => 'x', 'price' => '900', 'billing_note' => 'Until sold',
            'features' => [], 'service_level' => 'full'])->assertSessionHasNoErrors();
        $package = $this->storefront->ownPackages()->sole();
        $order = Order::query()->create(['public_id' => Str::lower((string) Str::ulid()), 'kind' => OrderKind::SellerPackage, 'status' => OrderStatus::Paid,
            'buyer_name' => 'K', 'buyer_email' => 'k@example.com', 'subtotal_cents' => 90000, 'discount_cents' => 0, 'total_cents' => 90000, 'gst_cents' => 8182,
            'paid_at' => now(), 'stripe_account' => 'acct_x']);
        $order->items()->create(['seller_package_id' => $package->id, 'description' => 'Jobs only', 'quantity' => 1, 'unit_price_cents' => 90000, 'total_cents' => 90000]);

        $this->assertSame(1, $order->items()->where('seller_package_id', $package->id)->count());
        // Sprint 69.4: agencies no longer see a package page; private selling is run by Soldly.
        $this->get('/agency/packages')->assertInertia(fn (AssertableInertia $page) => $page->component('areas/agency/private-selling-moved'));
    }
}
