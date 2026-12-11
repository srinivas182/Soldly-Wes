<?php

namespace Tests\Feature\Network;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Feeds\ExchangeRates;
use App\Domain\Feeds\Models\ScheduledFeed;
use App\Domain\Feeds\ScheduledFeeds;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Listing\Translations\ListingTranslation;
use App\Domain\Network\LicenceRules;
use App\Domain\Network\Models\NetworkMember;
use App\Domain\Network\Projects\Models\Project;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Syndication\Reaxml\PortalChecks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 18.5: overseas portals, currencies, languages and the United States. */
class InternationalTest extends TestCase
{
    use MakesNetworks, RefreshDatabase;

    private const APP = 'http://localhost';

    private const SITE = 'http://harbour.stores.soldly.test';

    private FakeAiClient $ai;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
        Storage::fake('public');
        $this->makeNetwork();
        $this->ai = new FakeAiClient;
        $this->app->instance(AiClient::class, $this->ai);
        DB::table('currency_rates')->insert([
            ['date' => now()->toDateString(), 'currency' => 'EUR', 'rate' => 0.6, 'created_at' => now(), 'updated_at' => now()],
            ['date' => now()->toDateString(), 'currency' => 'GBP', 'rate' => 0.5, 'created_at' => now(), 'updated_at' => now()],
            ['date' => now()->toDateString(), 'currency' => 'CNY', 'rate' => 4.75, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function listing(array $attributes = []): Listing
    {
        $listing = Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->principal->id, 'status' => ListingStatus::Active, 'listed_at' => now()->subDay(),
            'headline' => 'Brand new apartment', 'description' => str_repeat('Never lived in, with a north balcony. ', 4), 'street_number' => '12', 'street_name' => 'Harbour St',
            'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'price_mode' => 'exact', 'price_min' => 1000000, 'price_max' => null, 'latitude' => '-33.79', 'longitude' => '151.28',
            'property_type' => 'apartment', ...$attributes]);
        $path = "listings/{$listing->public_id}/p1.jpg";
        app(MediaStore::class)->put($path, 'jpeg-bytes', 'image/jpeg');
        ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => MediaType::Photo, 'path' => $path, 'variant_paths' => ['large' => $path], 'position' => 1, 'is_hero' => true]);

        return $listing;
    }

    public function test_exchange_rates_come_from_the_reserve_bank_for_every_currency(): void
    {
        $item = fn (string $c, string $v) => "<item><cb:statistics><cb:exchangeRate><cb:observation><cb:value>{$v}</cb:value></cb:observation><cb:targetCurrency>{$c}</cb:targetCurrency></cb:exchangeRate></cb:statistics></item>";
        Http::fake([ExchangeRates::RBA_FEED => Http::response('<rss>'.$item('USD', '0.6612').$item('CNY', '4.7801').$item('JPY', '9999999').'</rss>')]);
        $rates = app(ExchangeRates::class);
        $this->assertEqualsWithDelta(0.6612, $rates->refresh(), 0.0001);
        $this->assertEqualsWithDelta(4.7801, $rates->rate('CNY'), 0.0001);
        $this->assertSame(98.0, $rates->rate('JPY')); // an unbelievable rate isn't stored
        $this->assertSame(4780000, $rates->convert(1000000, 'CNY'));
        $this->assertSame(1.0, $rates->rate('AUD'));
    }

    public function test_overseas_feeds_send_new_homes_projects_and_approved_translations_in_the_portals_currency(): void
    {
        $new = $this->listing(['new_dwelling' => true]);
        $this->listing(['street_number' => '40', 'headline' => 'Established home']);
        ListingTranslation::query()->create(['listing_id' => $new->id, 'locale' => 'zh-Hans', 'headline' => '全新公寓', 'description' => '从未入住。', 'status' => 'approved']);
        ListingTranslation::query()->create(['listing_id' => $new->id, 'locale' => 'vi', 'headline' => 'Căn hộ mới', 'description' => 'Bản nháp.', 'status' => 'draft']);
        $project = Project::query()->forceCreate(['agency_id' => $this->agency->id, 'slug' => 'harbour-rise', 'name' => 'Harbour Rise', 'kind' => 'apartments', 'suburb_name' => 'Manly',
            'state' => 'NSW', 'status' => 'selling', 'description' => 'Twelve apartments by the beach.']);
        DB::table('project_lots')->insert(['project_id' => $project->id, 'lot_number' => '101', 'bedrooms' => 2, 'price_cents' => 95000000, 'status' => 'available', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->principal)->get(self::APP.'/agency/feeds')->assertInertia(fn (AssertableInertia $page) => $page->where('formats.kyero', 'Kyero XML')
            ->where('formats.rightmove_overseas', 'Rightmove Overseas XML')->where('formats.propertyguru', 'PropertyGuru XML'));
        $this->actingAs($this->principal)->post(self::APP.'/agency/feeds', ['name' => 'Kyero', 'format' => 'kyero', 'statuses' => ['active'], 'include_sold' => true,
            'schedule' => 'daily', 'delivery' => 'pull'])->assertSessionHasNoErrors();
        $feed = ScheduledFeed::query()->sole();
        $this->assertSame([false, false], [$feed->filters['include_sold'], $feed->filters['established']]);
        $run = app(ScheduledFeeds::class)->run($feed);
        $this->assertSame(1, $run->listings);
        $this->assertStringContainsString('established home', (string) json_encode($run->problems));

        $xml = simplexml_load_string((string) Storage::disk('local')->get((string) $feed->refresh()->latest_path) ?: app(MediaStore::class)->get((string) $feed->latest_path));
        $this->assertNotFalse($xml);
        $this->assertCount(2, $xml->property); // the new home and the project lot
        $this->assertSame('600000', (string) $xml->property[0]->price);
        $this->assertSame('EUR', (string) $xml->property[0]->currency);
        $this->assertSame('1', (string) $xml->property[0]->new_build);
        $this->assertSame('从未入住。', (string) $xml->property[0]->desc->zh);
        $this->assertSame('', (string) $xml->property[0]->desc->vi); // drafts never leave SoldSolo
        $this->assertSame('570000', (string) $xml->property[1]->price);
        $this->assertStringContainsString('/projects/harbour-rise', (string) $xml->property[1]->url->en);

        // Rightmove Overseas: pounds, and the AUD price too; established homes when the agency chooses.
        $this->actingAs($this->principal)->post(self::APP.'/agency/feeds', ['name' => 'Rightmove', 'format' => 'rightmove_overseas', 'statuses' => ['active'], 'include_sold' => false,
            'schedule' => 'daily', 'delivery' => 'pull', 'established' => true])->assertSessionHasNoErrors();
        $rightmove = ScheduledFeed::query()->where('format', 'rightmove_overseas')->sole();
        $this->assertSame(2, app(ScheduledFeeds::class)->run($rightmove)->listings);
        $out = (string) app(MediaStore::class)->get((string) $rightmove->refresh()->latest_path);
        $this->assertStringContainsString('<price currency="GBP">500000</price>', $out);
        $this->assertStringContainsString('<price_aud currency="AUD">1000000</price_aud>', $out);
    }

    public function test_agents_translate_listings_and_buyers_read_them_with_prices_in_their_currency(): void
    {
        $listing = $this->listing(['new_dwelling' => true]);
        $base = self::APP.'/agency/listings/'.$listing->public_id.'/languages';
        $this->actingAs($this->principal)->get($base)->assertInertia(fn (AssertableInertia $page) => $page->component('listing/languages')->where('available', true));
        $this->ai->push(json_encode(['headline' => '全新公寓', 'description' => '从未入住，带北向阳台。'], JSON_UNESCAPED_UNICODE) ?: '');
        $this->actingAs($this->principal)->post($base, ['locale' => 'zh-Hans'])->assertSessionHasNoErrors();
        $translation = ListingTranslation::query()->sole();
        $this->assertSame(['draft', '全新公寓'], [$translation->status, $translation->headline]);

        $page = fn (string $q = '') => $this->get(self::SITE.app(PublicListings::class)->path($listing).$q);
        auth()->logout();
        $page('?lang=zh-Hans')->assertInertia(fn (AssertableInertia $p) => $p->where('translations', [])->where('money.aud', 1000000)->where('money.rates.CNY', 4.75)
            ->where('money.foreign_buyers', true));

        $this->actingAs($this->principal)->put("{$base}/zh-Hans", ['headline' => '全新公寓', 'description' => '从未入住。'])->assertSessionHasErrors('checked');
        $this->actingAs($this->principal)->put("{$base}/zh-Hans", ['headline' => '全新公寓', 'description' => '从未入住。', 'checked' => true])->assertSessionHasNoErrors();
        auth()->logout();
        $page('?lang=zh-Hans')->assertInertia(fn (AssertableInertia $p) => $p->where('lang', 'zh-Hans')->where('translations.zh-Hans.description', '从未入住。'));
        $page('?lang=xx')->assertInertia(fn (AssertableInertia $p) => $p->where('lang', null));

        // The studio records that a home is brand new.
        $other = $this->listing(['status' => ListingStatus::Draft]);
        $this->actingAs($this->principal)->patchJson(self::APP.'/agency/listings/'.$other->public_id, ['new_dwelling' => true])->assertOk();
        $this->assertTrue($other->refresh()->new_dwelling);
    }

    public function test_networks_can_take_us_agents_and_sell_us_projects(): void
    {
        $this->assertArrayNotHasKey('US-TX', LicenceRules::states($this->agency->id));
        $this->actingAs($this->principal)->put(self::APP.'/agency/network', ['enabled' => true, 'join_open' => true, 'agreement_title' => 'Agreement', 'countries' => ['US']])->assertSessionHasNoErrors();
        $this->assertSame(['AU', 'US'], $this->network->refresh()->countries);
        $states = LicenceRules::states($this->agency->id);
        $this->assertSame(['Texas (US)', ['Broker license'], 'Salesperson license'], [$states['US-TX']['name'], $states['US-TX']['own'], $states['US-TX']['registered']]);

        auth()->logout();
        $this->post(self::SITE.'/join-our-network', ['membership_type_id' => $this->memberType->id, 'name' => 'Tex Agent', 'email' => 'tex@example.test', 'mobile' => '0400 000 111',
            'state' => 'US-TX', 'licence_basis' => 'registered', 'licence_kind' => 'Salesperson license', 'licence_number' => 'TX-12345', 'licence_expires_at' => now()->addYear()->toDateString(),
            'agree' => true])->assertSessionHasNoErrors();
        $member = NetworkMember::query()->sole();
        $this->assertSame('US-TX', $member->state);
        $this->assertStringContainsString('licensee in charge for US-TX', implode(' ', app(LicenceRules::class)->problems($member)));

        $this->actingAs($this->principal)->post(self::APP.'/agency/projects', ['name' => 'Austin Lofts', 'kind' => 'apartments', 'country' => 'US', 'suburb_name' => 'Austin', 'state' => 'NSW', 'postcode' => '2095'])
            ->assertSessionHasErrors(['state', 'postcode']);
        $this->actingAs($this->principal)->post(self::APP.'/agency/projects', ['name' => 'Austin Lofts', 'kind' => 'apartments', 'country' => 'US', 'suburb_name' => 'Austin', 'state' => 'TX', 'postcode' => '78701'])
            ->assertRedirect();
        $project = Project::query()->sole();
        $this->assertSame(['US', 'USD'], [$project->country, $project->currency]);
        $this->actingAs($this->principal)->get(self::APP.'/agency/projects/'.$project->id)->assertInertia(fn (AssertableInertia $page) => $page->where('project.currency', 'USD')
            ->has('countries.US.states', 51));

        // Australian portals and overseas feeds take Australian homes only.
        $us = $this->listing(['country' => 'US', 'currency' => 'USD']);
        $this->assertContains('country', array_column(app(PortalChecks::class)->for($us, new Portal(['key' => 'rea', 'name' => 'realestate.com.au', 'directory_status' => 'ready'])), 'key'));
    }
}
