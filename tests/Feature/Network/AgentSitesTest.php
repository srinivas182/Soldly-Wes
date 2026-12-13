<?php

namespace Tests\Feature\Network;

use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Network\NetworkMembers;
use App\Domain\Sale\Models\Sale;
use App\Domain\Sale\Results\SaleReview;
use App\Domain\Storefront\Domains\DnsLookup;
use App\Domain\Storefront\Domains\OwnDomains;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 18.2: every network agent's own website. */
class AgentSitesTest extends TestCase
{
    use MakesNetworks, RefreshDatabase;

    private const SITE = 'http://harbour.stores.soldly.test';

    /** @var array<string, list<string>> */
    public array $dns = [];

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('public');
        $this->makeNetwork();
        config(['soldly.domains.edge_host' => 'edge.soldly.test', 'soldly.domains.edge_ips' => ['203.0.113.10']]);
        $test = $this;
        $this->app->instance(DnsLookup::class, new class($test) extends DnsLookup
        {
            public function __construct(private readonly AgentSitesTest $test) {}

            public function records(string $host, string $type): array
            {
                return $this->test->dns[$type.' '.$host] ?? [];
            }
        });
    }

    public function test_joining_gives_an_agent_a_page_with_their_listings_sales_and_reviews(): void
    {
        $jane = $this->activeAgent('Jane Smith');
        $this->activeAgent('Jane Smith'); // same name, own address
        $this->assertSame(['jane-smith', 'jane-smith-2'], AgentSite::query()->orderBy('id')->pluck('slug')->all());

        $live = Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $jane->id, 'status' => ListingStatus::Active]);
        $sold = Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $jane->id, 'status' => ListingStatus::Sold, 'sold_at' => now()->subMonth(), 'listed_at' => now()->subMonths(2)]);
        Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->principal->id, 'status' => ListingStatus::Active]); // someone else's
        $sale = Sale::query()->create(['listing_id' => $sold->id, 'agency_id' => $this->agency->id, 'state' => 'NSW', 'price_cents' => 90000000, 'status' => 'settled', 'unconditional_at' => now()->subMonth(), 'settled_at' => now()->subDays(5)]);
        SaleReview::query()->forceCreate(['sale_id' => $sale->id, 'listing_id' => $sold->id, 'agency_id' => $this->agency->id, 'role' => 'seller', 'email' => 's@example.test', 'name' => 'Sue Seller',
            'status' => 'live', 'rating' => 5, 'text' => 'Jane was great.', 'token_hash' => str_repeat('a', 64), 'submitted_at' => now()]);

        $this->get(self::SITE.'/agents/jane-smith')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('storefront/agent-site')
            ->where('agent.name', 'Jane Smith')->has('listings', 1)->where('listings.0.id', $live->public_id)->has('sold', 1)
            ->where('figures', null) // fewer than 5 sales: no figures
            ->where('reviews.count', 1)->where('reviews.average', 5));
        $this->get(self::SITE.'/agents/nobody')->assertNotFound();
        $this->get('http://homes.soldly.test/agents/jane-smith')->assertNotFound(); // only on the network's own storefront
        $this->get(self::SITE.'/sitemap.xml')->assertSee('/agents/jane-smith');

        // A message and an appraisal request go to Jane's inbox.
        $this->post(self::SITE.'/agents/jane-smith/contact', ['kind' => 'appraisal', 'name' => 'Ann', 'email' => 'ann@example.test'])->assertSessionHasErrors('address');
        $this->post(self::SITE.'/agents/jane-smith/contact', ['kind' => 'appraisal', 'name' => 'Ann', 'email' => 'ann@example.test', 'address' => '4 Rose Lane, Manly'])->assertSessionHas('status');
        $enquiry = Enquiry::acrossAgencies()->sole();
        $this->assertSame([$jane->id, 'agent-appraisal'], [$enquiry->assigned_to, $enquiry->meta['page'] ?? null]);
        $this->assertStringContainsString('4 Rose Lane', (string) $enquiry->message);

        // Leaving the network takes the page down.
        $member = app(NetworkMembers::class)->memberFor($jane, $this->agency->id);
        $this->assertNotNull($member);
        app(NetworkMembers::class)->end($member, $this->principal);
        $this->get(self::SITE.'/agents/jane-smith')->assertNotFound();
    }

    public function test_agents_edit_their_page_and_connect_their_own_domain(): void
    {
        $jane = $this->activeAgent('Jane Smith');
        $this->actingAs($jane)->get('http://localhost/agent/website')->assertInertia(fn (AssertableInertia $page) => $page->component('areas/agent/website')
            ->where('site.url', self::SITE.'/agents/jane-smith'));
        // Sprint 33.2: every agent has a website; outside a network it starts as a draft, published through the builder.
        $this->actingAs($this->principal)->get('http://localhost/agent/website')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('network', false)->where('site.published', false));

        $this->actingAs($jane)->post('http://localhost/agent/website', ['headline' => 'Manly specialist', 'bio' => '<b>Ten</b> years selling.', 'areas' => ['manly', ' Fairlight', 'manly'],
            'languages' => ['English', 'Greek', 'Klingon'], 'accent_color' => 'red'])->assertSessionHasErrors(['accent_color', 'languages.2']);
        $this->actingAs($jane)->post('http://localhost/agent/website', ['headline' => 'Manly specialist', 'bio' => '<b>Ten</b> years selling.', 'areas' => ['manly', ' Fairlight', 'manly'],
            'languages' => ['English', 'Greek'], 'accent_color' => '#AA3311', 'hero' => UploadedFile::fake()->image('hero.jpg', 1600, 600)])->assertSessionHasNoErrors();
        $site = AgentSite::query()->where('user_id', $jane->id)->sole();
        $this->assertSame(['Manly', 'Fairlight'], $site->areas);
        $this->assertSame('Ten years selling.', $site->bio);
        Storage::disk('public')->assertExists((string) $site->hero_path);

        $this->actingAs($jane)->post('http://localhost/agent/website/domain', ['domain' => 'harbour.stores.soldly.test'])->assertSessionHasErrors('domain');
        $this->actingAs($jane)->post('http://localhost/agent/website/domain', ['domain' => 'https://www.JaneSmith.com.au/'])->assertSessionHasNoErrors();
        $this->assertSame(['janesmith.com.au', 'waiting'], [$site->refresh()->pending_domain, $site->domain_status]);
        $this->get('http://janesmith.com.au/')->assertNotFound(); // not working yet

        $this->dns = ['TXT _soldly.janesmith.com.au' => ['soldly-verify='.$site->domain_token], 'A janesmith.com.au' => ['203.0.113.10']];
        $this->actingAs($jane)->post('http://localhost/agent/website/domain/check')->assertSessionHas('status', 'Your domain is working.');
        $this->assertSame(['janesmith.com.au', 'active'], [$site->refresh()->domain, $site->domain_status]);
        $this->assertTrue(app(OwnDomains::class)->tlsAllowed('www.janesmith.com.au'));

        auth()->logout();
        $this->get('http://www.janesmith.com.au/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('storefront/agent-site')
            ->where('agent.headline', 'Manly specialist')->where('own_domain', true));
        $this->get('http://janesmith.com.au/contact-us')->assertOk(); // the network's pages work there too, without a redirect
        $this->artisan('soldly:agent-sites:domains')->assertSuccessful();

        $this->actingAs($jane)->delete('http://localhost/agent/website/domain')->assertSessionHas('status');
        auth()->logout();
        $this->get('http://janesmith.com.au/')->assertNotFound();
    }

    public function test_team_page_links_to_agent_pages(): void
    {
        $jane = $this->activeAgent('Jane Smith');
        $this->actingAs($this->principal)->put('http://localhost/agency/storefront/team', ['members' => [['user_id' => $jane->id, 'show' => true]]])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get(self::SITE.'/our-team')->assertInertia(fn (AssertableInertia $page) => $page->where('team.0.site', '/agents/jane-smith'));
        $this->assertInstanceOf(User::class, $jane);
    }
}
