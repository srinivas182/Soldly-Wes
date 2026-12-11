<?php

namespace Tests\Feature\Platform;

use App\Domain\Agency\Models\Agency;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Sprint 20.3: fixes from the super admin manual (O-04, O-05, O-09, O-15).
 */
class GoLiveFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->admin = User::factory()->superAdmin()->withTwoFactor()->create();
    }

    public function test_storefront_portals_explain_the_partner_agency_set_up_instead_of_a_404(): void
    {
        $agency = Agency::factory()->create(['name' => 'Harbour Homes', 'licence_number' => '20118876', 'licence_state' => 'NSW']);
        $agency->forceFill(['licence_verified_at' => null])->save();
        config(['syndication.house_agency_id' => null]);

        $this->actingAs($this->admin)->get('/admin/storefront/portals')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('admin/house-portals-setup')->where('configured', null)
                ->where('agencies.0.id', $agency->id)->where('agencies.0.licence', '20118876 NSW')->where('agencies.0.verified', false));

        config(['syndication.house_agency_id' => '999']);
        $this->get('/admin/storefront/portals')->assertInertia(fn (AssertableInertia $p) => $p->component('admin/house-portals-setup')->where('configured', '999'));

        config(['syndication.house_agency_id' => (string) $agency->id]);
        $this->get('/admin/storefront/portals')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('portals', false));
    }

    public function test_the_overview_counts_overdue_and_paused_subscriptions(): void
    {
        $plan = DB::table('agency_plans')->insertGetId(['slug' => 'starter', 'name' => 'Starter', 'summary' => 'One office', 'features' => '[]', 'monthly_price_cents' => 14900, 'yearly_price_cents' => 149000, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['past_due', 'paused', 'active'] as $status) {
            DB::table('agency_subscriptions')->insert(['agency_id' => Agency::factory()->create()->id, 'agency_plan_id' => $plan, 'interval' => 'month', 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->actingAs($this->admin)->get('/admin')->assertInertia(fn (AssertableInertia $p) => $p->where('stats.payment_problems', 2));
    }

    public function test_only_super_admins_are_told_they_can_use_the_website_builder(): void
    {
        $this->actingAs($this->admin)->get('/admin')->assertInertia(fn (AssertableInertia $p) => $p->where('auth.isSuperAdmin', true));
        $support = User::factory()->support()->withTwoFactor()->create();
        $this->actingAs($support)->get('/admin')->assertInertia(fn (AssertableInertia $p) => $p->where('auth.isSuperAdmin', false));
    }

    public function test_promo_code_errors_are_plain(): void
    {
        $this->actingAs($this->admin)->post('/admin/promo-codes', ['code' => 'SPRING20', 'kind' => 'percent', 'value' => ''])
            ->assertSessionHasErrors(['value' => 'Enter the discount.']);
        $this->post('/admin/promo-codes', ['code' => 'SPRING20', 'kind' => 'percent', 'value' => '120'])
            ->assertSessionHasErrors(['value' => 'A discount cannot be more than 100%.']);
    }
}
