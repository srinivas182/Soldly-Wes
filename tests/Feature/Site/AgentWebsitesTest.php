<?php

namespace Tests\Feature\Site;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Subscriptions\PlanPricing;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Site\Models\SitePage;
use App\Domain\Site\Notifications\AgentSiteNotice;
use App\Domain\Site\SiteBuilder;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 33.2: a website for every agent, in the builder, within the agency's rules. */
class AgentWebsitesTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'http://geelong.stores.soldly.test';

    private Agency $agency;

    private User $principal;

    private User $sam;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test']);
        Notification::fake();
        Storage::fake('public');
        $this->agency = Agency::factory()->create(['name' => 'Real Estate Geelong']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Real Estate Geelong', 'slug' => 'geelong']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Wes Principal']);
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
    }

    private function home(): SitePage
    {
        return SitePage::query()->where('site', SiteBuilder::forAgent(AgentSite::query()->where('user_id', $this->sam->id)->sole()))->where('slug', '')->sole();
    }

    public function test_every_agent_gets_a_draft_site_with_a_starter_page_about_them(): void
    {
        $this->actingAs($this->sam)->get('http://localhost/agent/website-builder')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('website/index')->where('shell', 'agent')->where('agentSite.published', false)->where('agentSite.approval', true)
            ->where('agentSite.lock', 'content')->has('agentSite.completeness.items', 8));
        $site = AgentSite::query()->where('user_id', $this->sam->id)->sole();
        $this->assertFalse($site->published); // not counted on the plan until approved
        $types = array_column($this->home()->draft['sections'], 'type');
        $this->assertSame(['hero', 'image_text', 'listings', 'testimonials', 'contact_form'], $types);
        $this->assertSame('Sam Agent', $this->home()->draft['sections'][0]['data']['heading']);

        $this->actingAs($this->sam)->get("http://localhost/agent/website-builder/pages/{$this->home()->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->component('website/edit')->missing('types.team')->missing('types.pricing')->has('types.listings')->where('agentReview.approval', true));
        $this->get(self::SITE.'/agents/sam-agent')->assertNotFound(); // a draft
    }

    public function test_the_brand_lock_limits_what_agents_change(): void
    {
        $this->actingAs($this->sam)->get('http://localhost/agent/website-builder');
        $home = $this->home();
        $sections = $home->draft['sections'];
        $edited = $sections;
        $edited[0]['data']['heading'] = 'Belmont’s home-selling specialist';
        $url = "http://localhost/agent/website-builder/pages/{$home->id}";

        $this->actingAs($this->sam)->put($url, ['title' => 'Home', 'sections' => array_slice($edited, 0, 3)])->assertSessionHasErrors('sections');
        $this->actingAs($this->sam)->put($url, ['title' => 'Home', 'sections' => $edited, 'look' => 'bold'])->assertSessionHasErrors('look');
        $this->actingAs($this->sam)->put($url, ['title' => 'Home', 'sections' => $edited])->assertSessionHas('status', 'draft-saved');
        // The editor sends "" for the plain look; that is no change (Wes demo guide, 20 Dec 2026).
        $this->actingAs($this->sam)->put($url, ['title' => 'Home', 'sections' => $edited, 'look' => ''])->assertSessionHas('status', 'draft-saved');
        $this->assertSame('Belmont’s home-selling specialist', $home->fresh()?->draft['sections'][0]['data']['heading']);
        $this->actingAs($this->sam)->post('http://localhost/agent/website-builder/pages', ['title' => 'About'])->assertSessionHasErrors('title');

        // Layout: sections and pages, up to five pages; still not the look.
        $this->agency->forceFill(['agent_site_lock' => 'layout'])->save();
        $this->actingAs($this->sam)->put($url, ['title' => 'Home', 'sections' => array_slice($edited, 0, 3)])->assertSessionHas('status', 'draft-saved');
        foreach (['My story', 'Selling', 'Buying', 'Suburbs'] as $title) {
            $this->actingAs($this->sam)->post('http://localhost/agent/website-builder/pages', ['title' => $title])->assertSessionHasNoErrors();
        }
        $this->actingAs($this->sam)->post('http://localhost/agent/website-builder/pages', ['title' => 'Sixth'])->assertSessionHasErrors('title');
    }

    public function test_publishing_waits_for_the_principal_and_then_counts_on_the_plan(): void
    {
        $this->actingAs($this->sam)->get('http://localhost/agent/website-builder');
        $home = $this->home();
        $before = app(PlanPricing::class)->billableAgents($this->agency);

        $this->actingAs($this->sam)->post("http://localhost/agent/website-builder/pages/{$home->id}/publish")->assertSessionHas('status', 'review-requested');
        $this->assertNull($home->fresh()?->published);
        Notification::assertSentTo($this->principal, AgentSiteNotice::class);
        $this->actingAs($this->principal)->get('http://localhost/agency/agent-websites')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/agent-websites')->where('waiting.0.agent', 'Sam Agent')->where('waiting.0.first', true));
        $this->actingAs($this->principal)->get("http://localhost/agency/agent-websites/pages/{$home->id}/preview")->assertOk();

        // Sent back first, with a note.
        $this->actingAs($this->principal)->post("http://localhost/agency/agent-websites/pages/{$home->id}/send-back", ['note' => ''])->assertSessionHasErrors('note');
        $this->actingAs($this->principal)->post("http://localhost/agency/agent-websites/pages/{$home->id}/send-back", ['note' => 'Add your licence number.'])->assertSessionHas('status');
        $this->assertSame('Add your licence number.', $home->fresh()?->review_note);
        Notification::assertSentTo($this->sam, AgentSiteNotice::class);

        $this->actingAs($this->sam)->post("http://localhost/agent/website-builder/pages/{$home->id}/publish");
        $this->actingAs($this->sam)->post("http://localhost/agency/agent-websites/pages/{$home->id}/approve")->assertForbidden(); // agents can't approve
        $this->actingAs($this->principal)->post("http://localhost/agency/agent-websites/pages/{$home->id}/approve")->assertSessionHas('status');
        $this->assertNotNull($home->fresh()?->published);
        $this->assertTrue(AgentSite::query()->where('user_id', $this->sam->id)->sole()->published);
        $this->assertSame($before + 1, app(PlanPricing::class)->billableAgents($this->agency));
        // Sprint 48.28 (Parul, J6-02): once live, buyers find Sam from the storefront's Our team.
        $this->get(self::SITE.'/our-team')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('storefront/team')->where('team.0.name', 'Sam Agent')->where('team.0.site', fn ($site) => str_starts_with((string) $site, '/agents/')));

        // With approval off, agents publish straight away.
        $this->actingAs($this->sam)->put('http://localhost/agency/agent-websites/rules', ['lock' => 'full', 'approval' => false])->assertForbidden();
        $this->actingAs($this->principal)->put('http://localhost/agency/agent-websites/rules', ['lock' => 'full', 'approval' => false])->assertSessionHas('status');
        $this->actingAs($this->sam)->post("http://localhost/agent/website-builder/pages/{$home->id}/publish")->assertSessionHas('status', 'page-published');
    }

    public function test_the_public_site_shows_the_agents_own_homes_and_messages_go_to_them(): void
    {
        $this->actingAs($this->sam)->get('http://localhost/agent/website-builder');
        $mine = Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->sam->id, 'status' => ListingStatus::Active]);
        Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->principal->id, 'status' => ListingStatus::Active]);
        $this->actingAs($this->principal)->put('http://localhost/agency/agent-websites/rules', ['lock' => 'layout', 'approval' => false]);
        $this->actingAs($this->sam)->post("http://localhost/agent/website-builder/pages/{$this->home()->id}/publish");
        $this->actingAs($this->sam)->post('http://localhost/agent/website-builder/pages', ['title' => 'About me']);
        $about = SitePage::query()->where('slug', 'about-me')->sole();
        $this->actingAs($this->sam)->post("http://localhost/agent/website-builder/pages/{$about->id}/publish");
        auth()->logout();

        $this->get(self::SITE.'/agents/sam-agent')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('site/page')->has('live.listings', 1)->where('live.listings.0.id', $mine->public_id)->where('live.contact_url', '/agents/sam-agent/contact'));
        $this->get(self::SITE.'/agents/sam-agent/about-me')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('site/page'));
        $this->get(self::SITE.'/agents/sam-agent/nope')->assertNotFound();

        $this->post(self::SITE.'/agents/sam-agent/contact', ['kind' => 'message', 'name' => 'Bea', 'email' => 'bea@buyer.test', 'message' => 'Can you appraise my place?'])->assertSessionHas('status');
        $this->assertDatabaseHas('enquiries', ['assigned_to' => $this->sam->id, 'email' => 'bea@buyer.test']);
        $this->assertSame(0, PipelineDeal::query()->count(), 'A plain message is not a seller prospect.');

        // Sprint 50.1: an appraisal request on Sam's own site is a seller prospect for Sam, like the agency site's.
        $this->post(self::SITE.'/agents/sam-agent/contact', ['kind' => 'appraisal', 'name' => 'Cal Owner', 'email' => 'Cal@Owner.test', 'phone' => '0412 555 111', 'address' => '4 Ocean Road, Torquay'])->assertSessionHas('status');
        $deal = PipelineDeal::query()->sole();
        $this->assertSame([$this->sam->id, 'new', 'appraisal_request', 'cal@owner.test', '4 Ocean Road, Torquay'], [$deal->agent_id, $deal->stage, $deal->source, $deal->email, $deal->address]);
        $this->assertNotNull($deal->contact_id, 'Linked to the contact made from the enquiry.');
        $this->assertDatabaseHas('enquiries', ['assigned_to' => $this->sam->id, 'email' => 'Cal@Owner.test']); // still in Sam's Inbox

        // Principals can take a site offline; its pages are kept.
        $site = AgentSite::query()->where('user_id', $this->sam->id)->sole();
        $this->actingAs($this->principal)->post("http://localhost/agency/agent-websites/{$site->id}/unpublish")->assertSessionHas('status');
        auth()->logout();
        $this->get(self::SITE.'/agents/sam-agent')->assertNotFound();
        $this->assertNotNull($this->home()->published);
    }

    public function test_the_details_page_has_a_video_and_completeness_but_no_publish_switch_outside_a_network(): void
    {
        $this->actingAs($this->sam)->get('http://localhost/agent/website')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('network', false)->where('builder_url', '/agent/website-builder')->has('completeness.items', 8));
        $this->actingAs($this->sam)->post('http://localhost/agent/website', ['published' => true, 'video_url' => 'https://example.com/me.mp4', 'languages' => ['English']])->assertSessionHasErrors('video_url');
        $this->actingAs($this->sam)->post('http://localhost/agent/website', ['published' => true, 'video_url' => 'https://www.youtube.com/watch?v=abc123', 'headline' => 'Belmont specialist', 'languages' => ['English']])->assertSessionHasNoErrors();
        $site = AgentSite::query()->where('user_id', $this->sam->id)->sole();
        $this->assertFalse($site->published); // publishing goes through the builder
        $this->assertSame('https://www.youtube.com/watch?v=abc123', $site->video_url);
    }

    public function test_agents_cannot_reach_other_agents_pages(): void
    {
        $jo = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Jo Agent']);
        $this->actingAs($this->sam)->get('http://localhost/agent/website-builder');
        $samHome = $this->home();
        $this->actingAs($jo)->get("http://localhost/agent/website-builder/pages/{$samHome->id}")->assertNotFound();
        $this->actingAs($jo)->post("http://localhost/agent/website-builder/pages/{$samHome->id}/publish")->assertNotFound();
        $other = Agency::factory()->create();
        Storefront::query()->create(['agency_id' => $other->id, 'name' => 'Other', 'slug' => 'other']);
        $outsider = User::factory()->memberOf($other, AgencyRole::Principal)->create();
        $this->actingAs($outsider)->post("http://localhost/agency/agent-websites/pages/{$samHome->id}/approve")->assertNotFound();
    }
}
