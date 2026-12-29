<?php

namespace Tests\Feature\MainSite;

use App\Domain\Seller\PrivateSelling;
use App\Domain\Shared\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 70.6 (owner, 29 Dec 2026): private selling is on by default, and every customer finds their own start. */
class StartFreeTrialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
    }

    public function test_private_selling_is_on_by_default_and_hq_can_still_close_it(): void
    {
        $this->assertStringContainsString("env('SOLDLY_HQ_PRIVATE_SALES', true)", (string) file_get_contents(config_path('soldly.php')));

        config(['soldly.hq_private_sales' => true]);
        $this->assertTrue(app(PrivateSelling::class)->open());

        app(Settings::class)->set(PrivateSelling::SETTING, false);
        $this->assertFalse(app(PrivateSelling::class)->open());
    }

    public function test_the_start_page_knows_whether_private_selling_is_open(): void
    {
        config(['soldly.hq_private_sales' => true]);
        $this->get('/join')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('platform/start')->where('sellersOpen', true));

        config(['soldly.hq_private_sales' => false]);
        $this->get('/join')->assertInertia(fn (AssertableInertia $p) => $p->where('sellersOpen', false));
    }

    public function test_how_it_works_opens_on_the_tab_asked_for(): void
    {
        config(['soldly.hq_private_sales' => true]);
        $this->get('/how-it-works')->assertInertia(fn (AssertableInertia $p) => $p->component('platform/how-it-works')->where('audience', 'agencies')->where('sellersOpen', true));
        $this->get('/how-it-works?for=agents')->assertInertia(fn (AssertableInertia $p) => $p->where('audience', 'agents'));
        $this->get('/how-it-works?for=sellers')->assertInertia(fn (AssertableInertia $p) => $p->where('audience', 'sellers'));

        config(['soldly.hq_private_sales' => false]);
        $this->get('/how-it-works?for=sellers')->assertInertia(fn (AssertableInertia $p) => $p->where('audience', 'agencies')->where('sellersOpen', false));
    }
}
