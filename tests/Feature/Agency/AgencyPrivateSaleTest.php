<?php

namespace Tests\Feature\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Payments;
use App\Domain\Billing\Promo\PromoCode;
use App\Domain\Billing\Promo\PromoCodes;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Storefront\Models\StorefrontPaymentAccount;
use App\Domain\Storefront\PackageTemplates;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

class AgencyPrivateSaleTest extends BillingTestCase
{
    private Agency $agency;

    private Storefront $storefront;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SellerPackageSeeder::class);
        Notification::fake();
        $this->agency = Agency::factory()->create();
        $this->storefront = Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour Private Sale', 'slug' => 'harbour']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
    }

    public function test_new_storefronts_start_with_an_editable_copy_of_soldlys_packages(): void
    {
        $this->assertSame(8, app(PackageTemplates::class)->copyTo($this->storefront));
        $this->assertSame(0, app(PackageTemplates::class)->copyTo($this->storefront)); // nothing twice

        $own = $this->storefront->ownPackages()->get();
        $this->assertSame(4, $own->where('is_addon', false)->count());
        $this->assertSame(4, $own->where('is_addon', true)->count());
        $this->assertSame(13, SellerPackage::query()->whereNull('storefront_id')->count()); // templates untouched (plus SoldSolo's own contract bundle, more calls and texts, the own number (Sprint 73.3), and landlord packages, which are not copied)

        // Sprint 69.4: private selling is run by Soldly alone, so an agency's storefront shows no packages.
        $this->storefront->ownPackages()->where('slug', 'plus')->update(['price_cents' => 99900]);
        $this->get('http://harbour.stores.soldly.test/')->assertInertia(fn (AssertableInertia $page) => $page->has('packages', 0));
    }

    public function test_agencies_manage_their_own_packages_and_add_ons(): void
    {
        $this->actingAs($this->principal)->post('/agency/packages', [
            'name' => 'Drone video',
            'summary' => 'Aerial video of your home and street.',
            'price' => '249.50',
            'is_addon' => true,
            'billing_note' => 'One-off',
            'features' => ['60-second edit', '', 'Music licensed'],
            'highlighted' => true,
        ])->assertSessionHasNoErrors();

        $addon = $this->storefront->ownPackages()->sole();
        $this->assertSame('drone-video', $addon->slug);
        $this->assertSame(24950, $addon->price_cents);
        $this->assertTrue($addon->is_addon);
        $this->assertFalse($addon->highlighted); // add-ons are never "most popular"
        $this->assertSame(['60-second edit', 'Music licensed'], $addon->features);

        $this->actingAs($this->principal)->post('/agency/packages', ['name' => 'Drone video', 'summary' => 'Again', 'price' => 1, 'billing_note' => 'x', 'features' => ['a']]);
        $this->assertSame('drone-video-2', $this->storefront->ownPackages()->latest('id')->first()?->slug);

        $this->actingAs($this->principal)->put('/agency/packages/'.$addon->id, [
            'name' => 'Drone video', 'summary' => 'Aerial video.', 'price' => 199, 'is_addon' => true, 'billing_note' => 'One-off', 'features' => ['Edit'], 'active' => false,
        ])->assertSessionHasNoErrors();
        $this->assertFalse($addon->refresh()->active);

        // A package that has been bought is hidden, not deleted.
        $order = $this->order([['Drone video', 19900]], [], $this->agency);
        $order->items()->update(['seller_package_id' => $addon->id]);
        $this->actingAs($this->principal)->delete('/agency/packages/'.$addon->id)->assertRedirect();
        $this->assertNotNull($addon->fresh());

        $other = $this->storefront->ownPackages()->where('slug', 'drone-video-2')->sole();
        $this->actingAs($this->principal)->delete('/agency/packages/'.$other->id)->assertRedirect();
        $this->assertNull($other->fresh());

        // Sprint 69.4: the page explains that private selling is run by Soldly and points to leads.
        $this->actingAs($this->principal)->get('/agency/packages')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/private-selling-moved')
            ->where('note', fn ($note) => str_contains($note, 'never compete with you')));
    }

    public function test_other_agencies_packages_and_soldlys_cannot_be_edited(): void
    {
        $soldly = SellerPackage::query()->whereNull('storefront_id')->firstOrFail();
        $this->actingAs($this->principal)->put('/agency/packages/'.$soldly->id, ['name' => 'Hacked', 'summary' => 'x', 'price' => 1, 'billing_note' => 'x', 'features' => ['x']])->assertNotFound();

        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->get('/agency/packages')->assertForbidden();
    }

    public function test_connecting_the_agencys_own_stripe_account(): void
    {
        Http::fake([
            'api.stripe.com/v1/accounts' => Http::response(['id' => 'acct_harbour']),
            'api.stripe.com/v1/account_links' => Http::response(['url' => 'https://connect.stripe.com/setup/s/abc']),
            'api.stripe.com/v1/accounts/acct_harbour' => Http::response(['id' => 'acct_harbour', 'charges_enabled' => false, 'details_submitted' => true, 'requirements' => ['currently_due' => ['external_account']]]),
        ]);

        $this->actingAs($this->principal)->withHeader('X-Inertia', 'true')->post('/agency/payments/connect')
            ->assertHeader('X-Inertia-Location', 'https://connect.stripe.com/setup/s/abc');
        $this->flushHeaders();
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1/accounts') && $r['type'] === 'standard' && $r['country'] === 'AU');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1/account_links') && $r['account'] === 'acct_harbour' && str_ends_with($r['return_url'], '/agency/payments/return'));

        $this->actingAs($this->principal)->get('/agency/payments/return')->assertRedirect('/agency/payments?connect=returned');
        $account = StorefrontPaymentAccount::query()->sole();
        $this->assertSame('restricted', $account->status);
        $this->assertSame(['external_account'], $account->requirements);
        $this->assertFalse($account->canTakePayments());

        // Stripe tells us when the account is ready.
        $this->webhook('account.updated', ['id' => 'acct_harbour', 'charges_enabled' => true, 'payouts_enabled' => true, 'details_submitted' => true, 'requirements' => ['currently_due' => []]], 'evt_a', 'acct_harbour')->assertOk();
        $this->assertTrue($account->refresh()->canTakePayments());
        $this->assertNotNull($account->connected_at);

        $this->actingAs($this->principal)->get('/agency/payments')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/payments')
            ->where('account.status', 'active')
            ->where('account.label', 'Connected'));

        $this->webhook('account.application.deauthorized', ['id' => 'ca_1'], 'evt_b', 'acct_harbour')->assertOk();
        $this->assertSame('disconnected', $account->refresh()->status);

        $admin = User::factory()->memberOf($this->agency, AgencyRole::Admin)->create();
        $this->actingAs($admin)->get('/agency/payments')->assertForbidden();
    }

    public function test_promo_codes_by_percent_and_amount_with_limits(): void
    {
        $this->actingAs($this->principal)->post('/agency/promo-codes', ['code' => 'spring 25!', 'kind' => 'percent', 'value' => '12.5', 'package_slugs' => ['plus'], 'max_uses' => 2])->assertSessionHasNoErrors();
        $this->actingAs($this->principal)->post('/agency/promo-codes', ['code' => 'SPRING25', 'kind' => 'amount', 'value' => 50])->assertSessionHasErrors('code');
        $this->actingAs($this->principal)->post('/agency/promo-codes', ['code' => 'BIG', 'kind' => 'percent', 'value' => 150])->assertSessionHasErrors('value');
        $this->actingAs($this->principal)->post('/agency/promo-codes', ['code' => 'FIFTY', 'kind' => 'amount', 'value' => 50, 'expires_at' => now()->addDays(3)->toDateString()])->assertSessionHasNoErrors();

        $codes = app(PromoCodes::class);
        $spring = $codes->find($this->storefront, 'spring25', ['plus']);
        $this->assertSame('SPRING25', $spring->code);
        $this->assertSame('12.5% off', $spring->label());
        $this->assertSame(16188, $codes->discount($spring, ['plus' => 129500, 'floor-plan' => 14900])); // only the package it applies to

        $fifty = $codes->find($this->storefront, 'FIFTY', ['free']);
        $this->assertSame(0, $codes->discount($fifty, ['free' => 0])); // never below zero
        $this->assertSame(5000, $codes->discount($fifty, ['essentials' => 69500]));

        foreach ([[null, 'SPRING25', ['plus']], [$this->storefront, 'NOPE', ['plus']], [$this->storefront, 'SPRING25', ['essentials']]] as [$sf, $code, $slugs]) {
            try {
                $codes->find($sf, $code, $slugs);
                $this->fail("{$code} should not apply");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('promo_code', $e->errors());
            }
        }

        // Counted when paid; used up after the limit.
        foreach ([1, 2] as $n) {
            $order = $this->order([['Plus', 129500]], ['promo_code_id' => $spring->id], $this->agency);
            app(Payments::class)->markPaid($order, 'pi_'.$n, 'card');
        }
        $this->assertSame(2, $spring->refresh()->uses);
        $this->assertFalse($spring->isUsable());
        $this->expectException(ValidationException::class);
        $codes->find($this->storefront, 'SPRING25', ['plus']);
    }

    public function test_expired_and_switched_off_codes(): void
    {
        $promo = PromoCode::query()->create(['storefront_id' => $this->storefront->id, 'code' => 'OLD', 'kind' => 'amount', 'amount' => 1000, 'expires_at' => now()->addDay()]);
        $this->actingAs($this->principal)->patch('/agency/promo-codes/'.$promo->id, ['active' => false])->assertRedirect();
        $this->assertFalse($promo->refresh()->active);

        $promo->update(['active' => true]);
        $this->travel(2)->days();
        try {
            app(PromoCodes::class)->find($this->storefront, 'OLD', ['plus']);
            $this->fail('expired');
        } catch (ValidationException $e) {
            $this->assertSame('That promo code has expired.', $e->errors()['promo_code'][0]);
        }

        $this->actingAs($this->principal)->get('/agency/promo-codes')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/promo-codes')
            ->where('codes.0.usable', false));
    }

    public function test_super_admin_manages_soldlys_own_promo_codes(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->post('/admin/promo-codes', ['code' => 'LAUNCH', 'kind' => 'percent', 'value' => 20])->assertSessionHasNoErrors();

        $promo = PromoCode::query()->sole();
        $this->assertNull($promo->storefront_id);
        $this->assertSame(2000, $promo->amount);
        $this->assertSame('LAUNCH', app(PromoCodes::class)->find(null, 'launch', ['plus'])->code);

        $this->actingAs($admin)->get('/admin/promo-codes')->assertInertia(fn (AssertableInertia $page) => $page->where('area', 'admin')->has('codes', 1)->has('packages', 13)); // with more calls and texts (Sprint 71.11) and the own number (Sprint 73.3)
        $this->actingAs($this->principal)->get('/admin/promo-codes')->assertForbidden();
    }

    public function test_agency_sign_up_copies_the_package_templates(): void
    {
        $this->seed(AgencyPlanSeeder::class);
        $this->post('http://localhost/agencies/join', [
            'plan' => 'starter', 'interval' => 'month', 'agency_name' => 'Bay Realty', 'abn' => '51 824 753 556', 'licence_number' => '123',
            'licence_state' => 'QLD', 'phone' => '07 5555 0100', 'terms' => true, 'name' => 'Bo', 'email' => 'bo@bay.test',
            'password' => 'a-long-Passw0rd!', 'password_confirmation' => 'a-long-Passw0rd!', 'email_code' => '123456',
        ])->assertRedirect();

        $this->assertSame(8, Storefront::query()->where('slug', 'bay-realty')->sole()->ownPackages()->count());
        $this->assertSame(0, Order::query()->count());
    }
}
