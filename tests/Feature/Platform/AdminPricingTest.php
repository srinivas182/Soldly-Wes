<?php

namespace Tests\Feature\Platform;

use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Shared\Audit\AuditLog;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AdminPricingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([AgencyPlanSeeder::class, SellerPackageSeeder::class]);
        $this->admin = User::factory()->superAdmin()->withTwoFactor()->create();
    }

    public function test_only_platform_staff_can_open_pricing(): void
    {
        $this->get('/admin/pricing')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/admin/pricing')->assertForbidden();
    }

    public function test_admin_sees_plans_packages_and_calculator(): void
    {
        $this->actingAs($this->admin)->get('/admin/pricing')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/pricing')
            ->has('plans', 6) // three agency plans and the three solo agent plans (Sprint 69.1)
            ->where('plans', fn ($plans) => collect($plans)->where('audience', 'solo')->count() === 3)
            ->has('packages', 13) // with the two landlord packages (Sprint 30.8), more calls and texts (Sprint 71.11) and the own number (Sprint 73.3)
            ->where('savings.commission_rate', 0.025)
            ->where('savings.compare_package', 'plus'));
    }

    public function test_admin_can_edit_an_agency_plan(): void
    {
        $plan = AgencyPlan::query()->where('slug', 'starter')->firstOrFail();

        $this->actingAs($this->admin)->put("/admin/pricing/plans/{$plan->id}", [
            'name' => 'Starter',
            'summary' => 'One office',
            'monthly_price' => '159.50',
            'yearly_price' => '1595',
            'trial_days' => 30,
            'max_offices' => 1,
            'max_members' => null,
            'features' => ['Unlimited sellers', 'Storefront'],
            'highlighted' => false,
            'active' => true,
        ])->assertSessionHas('status', 'plan-saved');

        $plan->refresh();
        $this->assertSame(15950, $plan->monthly_price_cents);
        $this->assertSame(159500, $plan->yearly_price_cents);
        $this->assertSame(30, $plan->trial_days);
        $this->assertNull($plan->max_members);
        $this->assertSame(['Unlimited sellers', 'Storefront'], $plan->features);
        $this->assertTrue(AuditLog::query()->where('event', 'agency_plan.updated')->where('user_id', $this->admin->id)->exists());
    }

    public function test_plan_edits_are_validated(): void
    {
        $plan = AgencyPlan::query()->firstOrFail();

        $this->actingAs($this->admin)->put("/admin/pricing/plans/{$plan->id}", [
            'name' => '',
            'summary' => 'x',
            'monthly_price' => '-5',
            'yearly_price' => 'abc',
            'trial_days' => 400,
            'features' => [],
        ])->assertSessionHasErrors(['name', 'monthly_price', 'yearly_price', 'trial_days', 'features']);
    }

    public function test_admin_can_edit_a_seller_package(): void
    {
        $package = SellerPackage::query()->where('slug', 'essentials')->firstOrFail();

        $this->actingAs($this->admin)->put("/admin/pricing/packages/{$package->id}", [
            'name' => 'Essentials',
            'summary' => 'Sell it yourself',
            'price' => '649',
            'billing_note' => 'Until sold',
            'features' => ['Major portals'],
            'highlighted' => false,
            'active' => true,
        ])->assertSessionHas('status', 'package-saved');

        $this->assertSame(64900, $package->refresh()->price_cents);
    }

    public function test_admin_can_change_the_savings_calculator(): void
    {
        $this->actingAs($this->admin)->put('/admin/pricing/savings', [
            'commission_percent' => '2.2',
            'compare_package' => 'essentials',
        ])->assertSessionHas('status', 'savings-saved');

        $settings = app(Settings::class);
        $this->assertSame(0.022, $settings->float('savings.commission_rate'));
        $this->assertSame('essentials', $settings->string('savings.compare_package'));
        $this->assertTrue(AuditLog::query()->where('event', 'setting.updated')->exists());

        $this->actingAs($this->admin)->put('/admin/pricing/savings', ['commission_percent' => '20', 'compare_package' => 'nope'])
            ->assertSessionHasErrors(['commission_percent', 'compare_package']);
    }
}
