<?php

namespace Tests\Feature\Site;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Site\Models\SitePage;
use App\Domain\Site\SiteBuilder;
use App\Domain\Site\Templates\AgentTemplates;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 51.8 (owner 21 Dec 2026): six agent templates with the agent's photo, rating and numbers, in the builder. */
class AgentTemplatesTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $sam;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test']);
        Notification::fake();
        Storage::fake('public');
        $this->agency = Agency::factory()->create(['name' => 'Real Estate Geelong']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Real Estate Geelong', 'slug' => 'geelong']);
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
        AgentProfile::query()->withoutGlobalScopes()->create(['agency_id' => $this->agency->id, 'user_id' => $this->sam->id, 'slug' => 'sam-agent',
            'title' => 'Sales agent', 'phone' => '0400 111 222', 'photo_path' => 'agents/sam.jpg']);
    }

    private function site(): AgentSite
    {
        return AgentSite::query()->where('user_id', $this->sam->id)->sole();
    }

    public function test_agents_see_six_designs_preview_them_with_their_own_details_and_use_one(): void
    {
        $this->actingAs($this->sam)->get('http://localhost/agent/website-builder')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('templates', 6)->where('templates.0.key', 'curve')->where('templates.5.name', 'Profile card'));
        $this->site()->forceFill(['areas' => ['Belmont', 'Highton']])->save();

        $this->actingAs($this->sam)->get('http://localhost/agent/website-builder/templates/dark/preview')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('site/page')
            ->where('page.look', 'agent-dark')
            ->where('page.sections.0.type', 'agent_profile')
            ->where('page.sections.0.data.style', 'dark')
            ->where('page.sections.0.data.eyebrow', 'Prestige property · Belmont')
            ->where('live.agent.name', 'Sam Agent')
            ->where('live.agent.title', 'Sales agent')
            ->where('live.agent.phone', '0400 111 222')
            ->where('live.agent.photo', fn (string $url) => str_ends_with($url, 'agents/sam.jpg'))
            ->where('live.agent.numbers.examples', true)); // too few real sales to judge the design: marked examples

        $this->actingAs($this->sam)->post('http://localhost/agent/website-builder/templates/editorial/apply')->assertSessionHas('status');
        $home = SitePage::query()->where('site', SiteBuilder::forAgent($this->site()))->where('slug', '')->sole();
        $this->assertSame('agent-editorial', $home->draft['look']);
        $this->assertSame('agent_profile', $home->draft['sections'][0]['type']);
        $this->assertStringContainsString('Belmont and Highton', $home->draft['sections'][0]['data']['text']);
        $this->assertSame('Talk to Sam', collect($home->draft['sections'])->firstWhere('type', 'contact_form')['data']['heading']);
        $this->assertNull($home->published, 'It arrives as a draft.');

        // The agent keeps editing in the builder with the template's look, even under the agency's strictest lock.
        $this->actingAs($this->sam)->put("http://localhost/agent/website-builder/pages/{$home->id}", ['title' => 'Home', 'sections' => $home->draft['sections'], 'look' => 'agent-curve'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->sam)->put("http://localhost/agent/website-builder/pages/{$home->id}", ['title' => 'Home', 'sections' => $home->draft['sections'], 'look' => 'prestige'])
            ->assertSessionHasErrors('look'); // the agency's own looks stay the agency's
    }

    public function test_every_template_is_complete_and_unknown_ones_are_refused(): void
    {
        $this->actingAs($this->sam)->get('http://localhost/agent/website-builder');
        foreach (AgentTemplates::rows() as $row) {
            $home = app(AgentTemplates::class)->home($this->site(), $row['key']);
            $types = array_column($home['sections'], 'type');
            $this->assertSame('agent_profile', $types[0], $row['key']);
            $this->assertContains('listings', $types, $row['key']);
            $this->assertContains('testimonials', $types, $row['key']);
            $this->assertContains('contact_form', $types, $row['key']);
            $this->assertDoesNotMatchRegularExpression('/\{[a-z0-9]+\}/', json_encode($home['sections']) ?: '', "{$row['key']} has no unfilled words");
        }
        $this->actingAs($this->sam)->post('http://localhost/agent/website-builder/templates/nope/apply')->assertSessionHasErrors('template');
    }
}
