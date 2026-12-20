<?php

namespace Tests\Feature\Ops;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Each throttled action has its own limit, not one counter per person (Wes demo guide, 20 Dec 2026). */
class ThrottlePerRouteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array']);
        Route::middleware(['web', 'throttle:3,1'])->post('/_t/busy', fn () => 'ok')->name('test.busy');
        Route::middleware(['web', 'throttle:2,1'])->post('/_t/strict', fn () => 'ok')->name('test.strict');
        Route::middleware(['web', 'throttle:2,1'])->post('/_t/unnamed', fn () => 'ok');
    }

    public function test_using_one_action_does_not_use_up_another(): void
    {
        $user = User::factory()->create();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        foreach (range(1, 3) as $i) {
            $this->actingAs($user)->post('/_t/busy')->assertOk();
        }
        $this->actingAs($user)->post('/_t/busy')->assertStatus(429);

        // Before: the strict action shared the busy one's counter and refused the first try.
        $this->actingAs($user)->post('/_t/strict')->assertOk();
        $this->actingAs($user)->post('/_t/strict')->assertOk();
        $this->actingAs($user)->post('/_t/strict')->assertStatus(429);
        $this->actingAs($user)->post('/_t/unnamed')->assertOk(); // routes without a name are told apart too

        // Another person has their own limits.
        $this->actingAs(User::factory()->create())->post('/_t/strict')->assertOk();
    }

    public function test_guests_are_limited_per_action_too(): void
    {
        $this->withoutMiddleware(VerifyCsrfToken::class);
        foreach (range(1, 3) as $i) {
            $this->post('/_t/busy')->assertOk();
        }
        $this->post('/_t/busy')->assertStatus(429);
        $this->post('/_t/strict')->assertOk();
    }
}
