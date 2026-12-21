<?php

namespace Tests\Feature\MainSite;

use App\Domain\Ideas\Release;
use App\Domain\Marketing\Showcase\FeatureCatalogue;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 36.2: the home page shows everything in one place and keeps up with what ships. */
class ShowcaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->seed(AgencyPlanSeeder::class);
    }

    public function test_home_shows_the_plans_and_the_trial_from_the_admin(): void
    {
        // Sprint 52.2: agencies only; the features are on Why Soldly, and the founding offer is off.
        $this->get('http://localhost/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('platform/home')
            ->missing('featureCount')->missing('packages')
            ->where('trialDays', 14)
            ->where('fromCents', 14900)
            ->where('founding', null)->where('brand.demoUrl', '/demo') // Sprint 52.4: the live demo booking page
            ->has('plans', 3));
    }

    public function test_recently_added_shows_published_releases_hq_leaves_on_the_site(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $shown = Release::query()->create(['title' => 'Services and fees', 'body' => "Sellers confirm their mobile to see your fees.\nMore detail.", 'audience' => 'pro']);
        $shown->forceFill(['published_at' => now()->subDay()])->save();
        $hidden = Release::query()->create(['title' => 'Internal fix', 'body' => 'x', 'audience' => 'pro']);
        $hidden->forceFill(['published_at' => now(), 'show_on_site' => false])->save();
        Release::query()->create(['title' => 'Draft', 'body' => 'y', 'audience' => 'everyone']);

        $this->get('http://localhost/')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('recent', 1)->where('recent.0.title', 'Services and fees')->where('recent.0.body', 'Sellers confirm their mobile to see your fees.'));

        $this->actingAs($admin)->put("/admin/releases/{$shown->id}/site", ['show_on_site' => false])->assertRedirect();
        $this->get('http://localhost/')->assertInertia(fn (AssertableInertia $page) => $page->has('recent', 0));
    }

    public function test_features_page_lists_everything_and_is_in_the_sitemap(): void
    {
        $this->get('http://localhost/features')->assertOk()
            ->assertSee('<link rel="canonical" href="http://localhost/features">', false)
            ->assertSee('<meta property="og:title" content="Why SoldSolo · SoldSolo">', false) // Sprint 52.3
            ->assertInertia(fn (AssertableInertia $page) => $page->component('platform/features')->where('count', FeatureCatalogue::count())->has('areas', 4));
        $this->get('http://localhost/sitemap.xml')->assertSee('http://localhost/features');
    }
}
