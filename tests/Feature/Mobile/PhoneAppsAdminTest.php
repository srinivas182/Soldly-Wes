<?php

namespace Tests\Feature\Mobile;

use App\Domain\Mobile\AppLinks;
use App\Domain\Mobile\Models\DeviceToken;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 15B.4: Admin → Phone apps. */
class PhoneAppsAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admins_see_the_status_save_the_ids_and_others_cannot(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        DeviceToken::query()->create(['user_id' => $admin->id, 'platform' => 'android', 'token' => str_repeat('a', 30)]);
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);

        $this->get('/admin/phone-apps')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('admin/phone-apps')
            ->where('checks.0.ok', false)->where('phones.android', 1)->where('kit.review_notes', fn (string $n) => str_contains($n, 'Purchases are not made in the app')));

        $this->put('/admin/phone-apps', ['app_id' => 'not an id', 'apple_team_id' => 'short'])->assertSessionHasErrors(['app_id', 'apple_team_id']);
        $fp = implode(':', array_fill(0, 32, 'C4'));
        $this->put('/admin/phone-apps', ['app_id' => 'au.com.soldly.app', 'android_sha256' => $fp, 'apple_team_id' => 'ab12cd34ef'])->assertRedirect();
        $this->assertSame('AB12CD34EF', app(Settings::class)->get(AppLinks::APPLE_TEAM_ID));
        $this->assertDatabaseHas('audit_logs', ['event' => 'phone_apps.ids_updated']);
        $this->get('/admin/phone-apps')->assertInertia(fn (AssertableInertia $page) => $page->where('checks.0.ok', true)->where('checks.1.ok', true)->where('checks.2.ok', true));
        $this->get('/.well-known/assetlinks.json')->assertOk();

        $this->actingAs(User::factory()->create())->get('/admin/phone-apps')->assertForbidden();
    }
}
