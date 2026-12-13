<?php

namespace Tests\Feature\MainSite;

use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Leads\Models\AgentSetting;
use App\Domain\Leads\Models\LeadAssignment;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Consent\Consent;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 29.3: Find an agent, profiles and appraisal requests to the agents the owner picks. */
class FindAgentTest extends TestCase
{
    use RefreshDatabase;

    private const MAIN = 'http://localhost';

    private Agency $harbour;

    private Suburb $manly;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.platform' => 'localhost']);
        Notification::fake();
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->manly = Suburb::query()->create(['name' => 'Manly', 'postcode' => '2095', 'state' => 'NSW', 'slug' => 'manly-nsw-2095']);
        $this->harbour = $this->agency('Harbour Realty', 'harbour');
    }

    private function agency(string $name, string $slug, bool $onMainSite = true): Agency
    {
        $agency = Agency::factory()->create(['name' => $name, 'status' => AgencyStatus::Active]);
        Storefront::query()->create(['agency_id' => $agency->id, 'name' => $name, 'slug' => $slug, 'show_on_main_site' => $onMainSite]);

        return $agency;
    }

    private function agent(Agency $agency, string $name, bool $shown = true): AgentProfile
    {
        $user = User::factory()->create(['name' => $name]);
        $agency->memberships()->create(['user_id' => $user->id, 'role' => 'agent', 'status' => 'active', 'joined_at' => now()]);

        return AgentProfile::query()->withoutGlobalScopes()->create([
            'agency_id' => $agency->id, 'user_id' => $user->id, 'slug' => str($name)->slug().'-'.$user->id, 'title' => 'Sales agent',
            'bio' => 'Selling homes on the northern beaches.', 'show_on_storefront' => $shown,
        ]);
    }

    private function listing(AgentProfile $agent, ListingStatus $status = ListingStatus::Active): Listing
    {
        return Listing::factory()->create([
            'agency_id' => $agent->agency_id, 'lead_agent_id' => $agent->user_id, 'seller_id' => User::factory()->create()->id, 'status' => $status,
            'listing_type' => ListingType::Sale, 'category' => PropertyCategory::Residential, 'property_type' => 'house', 'suburb_name' => 'Manly',
            'state' => 'NSW', 'postcode' => '2095', 'price_mode' => 'exact', 'price_min' => 1500000, 'price_max' => null, 'show_price' => true,
            'sale_method' => SaleMethod::PrivateTreaty, 'listed_at' => now(), 'sold_at' => $status === ListingStatus::Sold ? now()->subMonth() : null,
        ]);
    }

    public function test_the_directory_lists_shown_agents_with_their_numbers_and_finds_them_by_place(): void
    {
        $sam = $this->agent($this->harbour, 'Sam Reid');
        $this->listing($sam);
        $this->listing($sam, ListingStatus::Sold);
        $this->agent($this->harbour, 'Hidden Helper', false);
        $this->agent($this->agency('Quiet Realty', 'quiet', false), 'Quiet Agent');
        $far = $this->agent($this->agency('Far Away', 'far'), 'Far Agent');

        $this->get(self::MAIN.'/agents')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('platform/agents')
            ->has('agents', 2)
            ->where('maxPicks', 3));

        $this->get(self::MAIN.'/agents?place=Manly')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('agents', 1)
            ->where('agents.0.name', 'Sam Reid')
            ->where('agents.0.agency', 'Harbour Realty')
            ->where('agents.0.for_sale', 1)
            ->where('agents.0.sold', 1)
            ->where('agents.0.areas', ['Manly']));

        // A territory counts as covering the suburb, even with no homes there yet.
        $setting = AgentSetting::query()->create(['agency_id' => $far->agency_id, 'user_id' => $far->user_id, 'working' => true]);
        $setting->suburbs()->attach($this->manly->id);
        $this->get(self::MAIN.'/agents?place=2095')->assertInertia(fn (AssertableInertia $page) => $page->has('agents', 2));
        $this->get(self::MAIN.'/agents?place='.urlencode('Manly NSW 2095'))->assertInertia(fn (AssertableInertia $page) => $page->has('agents', 2));
        $this->get(self::MAIN.'/agents?name=far')->assertInertia(fn (AssertableInertia $page) => $page->has('agents', 1)->where('agents.0.name', 'Far Agent'));
    }

    public function test_an_agent_has_a_profile_page_and_old_names_redirect(): void
    {
        $sam = $this->agent($this->harbour, 'Sam Reid');
        $this->listing($sam);
        $hidden = $this->agent($this->harbour, 'Hidden Helper', false);

        $this->get(self::MAIN."/agent/{$sam->id}-sam-reid")->assertOk()
            ->assertSee('"@type":"RealEstateAgent"', false)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('platform/agent')
                ->where('agent.name', 'Sam Reid')
                ->where('agent.bio', 'Selling homes on the northern beaches.')
                ->has('homes', 1));
        $this->get(self::MAIN."/agent/{$sam->id}-old-name")->assertRedirect("/agent/{$sam->id}-sam-reid");
        $this->get(self::MAIN."/agent/{$hidden->id}-hidden-helper")->assertNotFound();
    }

    public function test_an_agency_has_a_profile_page(): void
    {
        $this->agent($this->harbour, 'Sam Reid');

        $this->get(self::MAIN.'/agencies/harbour')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('platform/agency')
            ->where('agency.name', 'Harbour Realty')
            ->has('team', 1));
        $this->get(self::MAIN.'/agencies/quiet-nobody')->assertNotFound();
        $this->get(self::MAIN.'/agencies/join')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('platform/join'));
    }

    public function test_an_appraisal_request_goes_only_to_the_agents_picked_by_name(): void
    {
        $sam = $this->agent($this->harbour, 'Sam Reid');
        $aisha = $this->agent($this->harbour, 'Aisha Patel');
        $other = $this->agency('Coastline', 'coastline');
        $ben = $this->agent($other, 'Ben Carter');
        $this->agent($other, 'Not Picked');

        $this->get(self::MAIN."/appraisal?agents={$sam->id},{$ben->id}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('platform/appraisal')->has('agents', 2));

        $this->post(self::MAIN.'/appraisal', [
            'agents' => [$sam->id, $ben->id], 'name' => 'Kate Wilson', 'email' => 'Kate@Example.com', 'phone' => '0412 345 678',
            'address' => '7 Elm Court', 'suburb' => 'Manly NSW 2095', 'property_type' => 'house', 'timing' => '3_months', 'consent' => '1',
        ])->assertRedirect('/appraisal/sent');

        $deals = PipelineDeal::query()->where('source', 'appraisal_request')->get();
        $this->assertCount(2, $deals);
        $this->assertEqualsCanonicalizing([$sam->user_id, $ben->user_id], $deals->pluck('agent_id')->all());
        $this->assertNotContains($aisha->user_id, $deals->pluck('agent_id')->all());
        $deal = $deals->firstWhere('agent_id', $sam->user_id);
        $this->assertSame('kate@example.com', $deal?->email);
        $this->assertSame($this->manly->id, $deal?->suburb_id);
        $this->assertSame('7 Elm Court, Manly NSW 2095', $deal?->address);
        $this->assertStringContainsString('In the next 3 months', (string) $deal?->message);
        $this->assertSame('Asked for by name', LeadAssignment::query()->where('lead_id', $deal?->id)->value('rule'));
        $this->assertSame(1, Consent::query()->where('purpose', 'main_appraisal_request')->count());

        $this->followingRedirects()->get(self::MAIN.'/appraisal/sent')->assertOk();
    }

    public function test_an_agency_request_is_shared_by_the_agencys_own_rules(): void
    {
        $this->agent($this->harbour, 'Sam Reid');

        $this->post(self::MAIN.'/appraisal', [
            'agency' => 'harbour', 'name' => 'Kate Wilson', 'email' => 'kate@example.com', 'address' => '7 Elm Court', 'suburb' => 'Manly 2095', 'consent' => '1',
        ])->assertRedirect('/appraisal/sent');

        $deal = PipelineDeal::query()->sole();
        $this->assertSame($this->harbour->id, $deal->agency_id);
        $this->assertNotSame('Asked for by name', LeadAssignment::query()->where('lead_id', $deal->id)->value('rule'));
    }

    public function test_a_request_needs_consent_at_least_one_agent_and_at_most_three(): void
    {
        $agents = collect(range(1, 4))->map(fn ($i) => $this->agent($this->harbour, "Agent {$i}"));
        $base = ['name' => 'Kate', 'email' => 'kate@example.com', 'address' => '7 Elm Court', 'suburb' => 'Manly 2095'];

        $this->post(self::MAIN.'/appraisal', [...$base, 'agents' => [$agents[0]->id]])->assertSessionHasErrors('consent');
        $this->post(self::MAIN.'/appraisal', [...$base, 'consent' => '1', 'agents' => $agents->pluck('id')->all()])->assertSessionHasErrors('agents');
        $this->post(self::MAIN.'/appraisal', [...$base, 'consent' => '1', 'agents' => [999999]])->assertSessionHasErrors('agents');
        $this->assertSame(0, PipelineDeal::query()->count());
    }

    public function test_agent_and_agency_profiles_are_in_the_sitemap(): void
    {
        $sam = $this->agent($this->harbour, 'Sam Reid');
        $hidden = $this->agent($this->harbour, 'Hidden Helper', false);

        $xml = (string) $this->get(self::MAIN.'/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString("<loc>http://localhost/agent/{$sam->id}-sam-reid</loc>", $xml);
        $this->assertStringNotContainsString("/agent/{$hidden->id}-", $xml);
        $this->assertStringContainsString('<loc>http://localhost/agencies/harbour</loc>', $xml);
    }

    public function test_find_an_agent_appears_in_the_main_site_menu(): void
    {
        $this->get(self::MAIN.'/')->assertInertia(fn (AssertableInertia $page) => $page->where('brand.mainPages', fn ($pages) => collect($pages)->contains('agents')));
    }
}
