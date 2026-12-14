<?php

namespace Tests\Feature\Site;

use App\Domain\Site\Models\SitePage;
use App\Domain\Site\Sections;
use App\Domain\Site\SiteBuilder;
use App\Domain\Site\SiteStarter;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Sprint 19.6 published the agency landing page as the builder home page. Sprint 29.2 gave the
 * main site its own home, so the untouched starter is taken off the site; the owner's own page is
 * never touched.
 */
class SiteStarterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.platform' => 'localhost']);
        $this->seed(AgencyPlanSeeder::class);
    }

    /** The agency starter as Sprint 19.6 published it on earlier deploys. */
    private function publishOldStarter(): SitePage
    {
        $builder = app(SiteBuilder::class);
        $page = $builder->home('platform');
        $page->forceFill(['draft' => ['sections' => Sections::clean(SiteStarter::platformHome(), 'platform'), 'seo' => SiteStarter::platformSeo()]])->save();
        $builder->publishAs($page, null);

        return $page->refresh();
    }

    public function test_the_untouched_agency_starter_is_taken_off_the_main_site_and_kept_as_a_draft(): void
    {
        $page = $this->publishOldStarter();
        $this->get('/')->assertInertia(fn (AssertableInertia $p) => $p->component('site/page'));

        $this->assertSame(0, Artisan::call('soldly:site:starter'));
        $this->assertStringContainsString('taken off the main site', Artisan::output());

        $page->refresh();
        $this->assertNull($page->published);
        $this->assertSame('hero-main', $page->draft['sections'][0]['id']);
        $this->get('/')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('platform/home'));
        $this->get('/for-agents')->assertStatus(301); // Sprint 36.1: the software page is "/"

        // Running again on the next deploy changes nothing and publishes nothing.
        Artisan::call('soldly:site:starter');
        $this->assertStringContainsString('Nothing to change', Artisan::output());
        $this->assertNull($page->refresh()->published);
    }

    public function test_the_owners_own_home_page_is_never_replaced(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $builder = app(SiteBuilder::class);
        $home = $builder->home('platform', $admin);
        $builder->saveDraft($home, 'Home', [['type' => 'cta', 'data' => ['heading' => 'My own page']]], [], false, $admin);
        $builder->publish($home, $admin);

        Artisan::call('soldly:site:starter');
        $this->assertStringContainsString('Nothing to change', Artisan::output());
        $this->assertSame('My own page', $home->refresh()->published['sections'][0]['data']['heading']);
        $this->assertSame(1, SitePage::query()->count());
    }

    public function test_nothing_is_published_on_deploy_and_a_new_builder_home_starts_with_the_software_page(): void
    {
        Artisan::call('soldly:site:starter');
        $this->assertSame(0, SitePage::query()->count());

        $home = app(SiteBuilder::class)->home('platform');
        $this->assertNull($home->published);
        // Sprint 36.1: the main site sells the software, so a new builder home starts from that page.
        $this->assertSame('Win the sellers who were never going to pay full commission.', $home->draft['sections'][0]['data']['heading']);
        $this->assertTrue(SiteStarter::isUntouchedStarter($home->draft['sections']));
    }
}
