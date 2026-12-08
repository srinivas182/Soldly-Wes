<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class PlatformAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_regular_users_cannot_open_the_admin_area(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_staff_without_two_step_login_must_set_it_up_first(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create())
            ->get('/admin')
            ->assertRedirect('/settings/two-factor')
            ->assertSessionHas('status', 'two-factor-required');
    }

    public function test_super_admin_with_two_step_login_can_open_the_admin_area(): void
    {
        $this->actingAs(User::factory()->superAdmin()->withTwoFactor()->create())->get('/admin')->assertOk();
    }

    public function test_support_staff_can_open_the_admin_area(): void
    {
        $this->actingAs(User::factory()->support()->withTwoFactor()->create())->get('/admin')->assertOk();
    }

    public function test_super_admin_passes_every_gate(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $support = User::factory()->support()->create();

        $this->assertTrue(Gate::forUser($admin)->allows('manage-agency-billing'));
        $this->assertTrue(Gate::forUser($support)->allows('access-admin'));
        $this->assertFalse(Gate::forUser($support)->allows('manage-agency-billing'));
    }
}
