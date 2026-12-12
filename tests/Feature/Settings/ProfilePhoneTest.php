<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** A seller adds a mobile number on their profile, which finishes the checklist step (Sprint 26.2, S-10). */
class ProfilePhoneTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_phone_number_is_checked_tidied_and_shown(): void
    {
        $user = User::factory()->create(['name' => 'Olivia Grant', 'email' => 'olivia@example.test', 'phone' => null]);

        $this->actingAs($user)->patch('/settings/profile', ['name' => 'Olivia Grant', 'email' => 'olivia@example.test', 'phone' => '0412555019'])
            ->assertSessionHasNoErrors();
        $this->assertSame('0412 555 019', $user->refresh()->phone);
        $this->actingAs($user)->get('/settings/profile')->assertInertia(fn (AssertableInertia $page) => $page->where('phone', '0412 555 019'));

        $this->actingAs($user)->patch('/settings/profile', ['name' => 'Olivia Grant', 'email' => 'olivia@example.test', 'phone' => '12345'])
            ->assertSessionHasErrors('phone');
        $this->assertSame('0412 555 019', $user->refresh()->phone);

        // Leaving it out of the form keeps it; clearing it removes it.
        $this->actingAs($user)->patch('/settings/profile', ['name' => 'Olivia G', 'email' => 'olivia@example.test'])->assertSessionHasNoErrors();
        $this->assertSame('0412 555 019', $user->refresh()->phone);
        $this->actingAs($user)->patch('/settings/profile', ['name' => 'Olivia G', 'email' => 'olivia@example.test', 'phone' => ''])->assertSessionHasNoErrors();
        $this->assertNull($user->refresh()->phone);
    }
}
