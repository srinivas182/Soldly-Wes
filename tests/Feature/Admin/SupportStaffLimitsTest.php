<?php

namespace Tests\Feature\Admin;

use App\Domain\Identity\Enums\PlatformRole;
use App\Http\Middleware\EnsurePlatformStaff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Sprint 48.10: support staff look everywhere but only act on the customer-service queues. */
class SupportStaffLimitsTest extends TestCase
{
    use RefreshDatabase;

    private function support(): User
    {
        return User::factory()->withTwoFactor()->create(['platform_role' => PlatformRole::Support]);
    }

    public function test_support_cannot_change_prices_or_gst(): void
    {
        $support = $this->support();
        $this->actingAs($support)->get('/admin/pricing')->assertOk();
        $this->actingAs($support)->put('/admin/pricing/gst', ['percent' => 12])
            ->assertForbidden()->assertSee('Ask a super admin to make this change.');
        $this->assertNull(DB::table('platform_settings')->where('key', 'billing.gst_percent')->value('value'));
    }

    public function test_support_can_work_the_customer_service_queues(): void
    {
        foreach (['admin.approvals.approve', 'admin.enquiries.update', 'admin.trust.duplicates.dismiss', 'admin.privacy.export', 'admin.ideas.status',
            'admin.moves.assign', 'admin.agencies.licence.verify', 'admin.contracts.resend', 'admin.website-requests.done', 'admin.marketplace.review'] as $name) {
            $this->assertTrue(EnsurePlatformStaff::supportMayChange($name), $name);
        }
        foreach (['admin.pricing.gst', 'admin.pricing.plans', 'admin.billing.refund', 'admin.promo-codes.store', 'admin.partners.payouts.generate',
            'admin.listings.update', 'admin.storefront.update', 'admin.releases.store', 'admin.marketplace.paid', null] as $name) {
            $this->assertFalse(EnsurePlatformStaff::supportMayChange($name), (string) $name);
        }
    }

    public function test_every_support_queue_in_the_list_is_a_real_route(): void
    {
        $names = array_keys(Route::getRoutes()->getRoutesByName());
        foreach (EnsurePlatformStaff::SUPPORT_MAY_CHANGE as $prefix) {
            $this->assertNotEmpty(array_filter($names, fn ($n) => str_starts_with($n, $prefix)), "No route starts with {$prefix}");
        }
    }

    public function test_super_admin_pages_say_who_can_open_them(): void
    {
        $this->actingAs($this->support())->get('/admin/revenue')->assertForbidden()->assertSee('Only a super admin can open this.');
    }

    public function test_super_admins_are_not_limited(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->put('/admin/pricing/gst', ['percent' => 10])->assertRedirect();
    }
}
