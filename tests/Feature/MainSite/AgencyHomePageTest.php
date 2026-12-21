<?php

namespace Tests\Feature\MainSite;

use App\Domain\Agency\Models\Agency;
use App\Domain\Marketing\Showcase\FoundingOffer;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 52.2: the agencies-only home page, How it works, Designs and the founding-agency offer. */
class AgencyHomePageTest extends TestCase
{
    use RefreshDatabase;

    private const MAIN = 'http://localhost';

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->seed(AgencyPlanSeeder::class);
    }

    public function test_how_it_works_and_every_design_have_their_own_pages(): void
    {
        $this->get(self::MAIN.'/how-it-works')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('platform/how-it-works'));

        $this->get(self::MAIN.'/designs')->assertOk()
            ->assertSee('<link rel="canonical" href="http://localhost/designs">', false)
            ->assertInertia(fn (AssertableInertia $page) => $page->component('platform/designs')->has('designs', 10)
                ->where('designs.0.key', 'classic')->where('designs.0.image', '/images/site-templates/previews/classic.jpg'));
    }

    public function test_the_founding_offer_is_off_until_hq_switches_it_on_and_counts_real_agencies(): void
    {
        $this->get(self::MAIN.'/')->assertInertia(fn (AssertableInertia $page) => $page->where('founding', null));

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->put('/admin/pricing/founding', ['enabled' => true, 'places' => 10, 'months' => 24])
            ->assertRedirect()->assertSessionHas('status', 'founding-saved');
        Agency::factory()->count(3)->create(['status' => 'active']);
        Agency::factory()->create(['status' => 'suspended']);

        $this->get(self::MAIN.'/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('founding', ['places' => 10, 'taken' => 3, 'months' => 24]));
        $this->actingAs($admin)->get('/admin/pricing')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('founding', ['enabled' => true, 'places' => 10, 'months' => 24]));

        // Every place taken: the offer comes off the page by itself.
        app(FoundingOffer::class)->save(['enabled' => true, 'places' => 3, 'months' => 24]);
        $this->get(self::MAIN.'/')->assertInertia(fn (AssertableInertia $page) => $page->where('founding', null));
    }

    public function test_only_hq_can_change_the_founding_offer(): void
    {
        $this->actingAs(User::factory()->create())->put('/admin/pricing/founding', ['enabled' => true, 'places' => 10, 'months' => 24])->assertForbidden();
        $this->assertNull(app(FoundingOffer::class)->forHomePage());
    }
}
