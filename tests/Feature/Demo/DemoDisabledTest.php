<?php

namespace Tests\Feature\Demo;

use App\Domain\Demo\Demo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sprint 14.6: with demo mode off (the live site), none of it exists. */
class DemoDisabledTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_pages_and_the_reset_are_unavailable_on_the_live_site(): void
    {
        config(['inertia.ssr.enabled' => false]);
        $this->assertFalse(Demo::enabled());
        $this->get('/demo/messages')->assertNotFound();
        $this->post('/demo/sign-in', ['role' => 'agent'])->assertNotFound();
        $this->get('/demo/checkout/cs_abc')->assertNotFound();
        $this->get('/login')->assertOk()->assertHeaderMissing('X-Robots-Tag')->assertInertia(fn ($page) => $page->where('demo', null));
        $this->get('/robots.txt')->assertOk()->assertSee('Allow: /', false);
        $this->artisan('soldly:demo:reset --force')->assertFailed();
    }
}
