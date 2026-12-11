<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Sprint 20.1: Settings open inside the area the person last used, and SoldSolo staff cannot
 * delete their own account (the platform must never be left without a super admin).
 */
class SettingsInAreaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
    }

    public function test_settings_open_in_the_persons_home_area(): void
    {
        $buyer = User::factory()->create();

        $this->actingAs($buyer)->get('/settings/profile')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('settings/profile')->where('settingsArea', 'buyer')->where('canDelete', true));
    }

    public function test_settings_remember_the_last_area_used(): void
    {
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)->get('/settings/password')->assertInertia(fn (AssertableInertia $page) => $page->where('settingsArea', 'admin'));
        $this->get('/buyer')->assertOk();
        $this->get('/settings/password')->assertInertia(fn (AssertableInertia $page) => $page->where('settingsArea', 'buyer'));
    }

    public function test_staff_cannot_delete_their_own_account(): void
    {
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)->get('/settings/profile')->assertInertia(fn (AssertableInertia $page) => $page->where('canDelete', false));
        $this->from('/settings/profile')->delete('/settings/profile', ['password' => 'password'])
            ->assertRedirect('/settings/profile')->assertSessionHasErrors('password');
        $this->assertModelExists($admin);
        $this->assertAuthenticatedAs($admin);
    }
}
