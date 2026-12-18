<?php

namespace Tests\Feature\Fixes;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 48.13: fixes from the testers' observations report (18 Dec 2026). */
class TesterFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_sign_out_from_the_admin_area_goes_to_the_sign_in_page_not_the_public_site(): void
    {
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        $this->get('/login')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('auth/login')
            ->where('status', 'You have signed out.'));
    }

    public function test_the_old_appearance_page_now_opens_the_profile_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/settings/appearance')->assertStatus(301)->assertRedirect('/settings/profile');
    }

    public function test_every_page_asks_the_browser_for_the_light_design(): void
    {
        $this->get('/login')->assertOk()->assertSee('<html lang="en-AU" style="color-scheme: light">', false);
    }
}
