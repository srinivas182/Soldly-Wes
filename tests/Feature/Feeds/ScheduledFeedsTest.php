<?php

namespace Tests\Feature\Feeds;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Feeds\ExchangeRates;
use App\Domain\Feeds\Models\ScheduledFeed;
use App\Domain\Feeds\Notifications\FeedFailing;
use App\Domain\Feeds\ScheduledFeeds;
use App\Domain\Feeds\Transports\FeedDeliveryFailed;
use App\Domain\Feeds\Transports\FeedTransport;
use App\Domain\Feeds\Transports\FeedTransports;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Shared\Http\SafeUrl;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ScheduledFeedsTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    /** @var list<array{settings: array<string, mixed>, name: string, content: string}> */
    private array $uploads = [];

    private bool $serverDown = false;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test']);
        Storage::fake('local');
        Storage::fake('public');
        Notification::fake();
        Http::preventStrayRequests();
        $this->app->instance(SafeUrl::class, new SafeUrl(fn (string $host): array => ['93.184.216.34']));
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'status' => AgencyStatus::Active, 'slug' => 'harbour-realty']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $test = $this;
        app(FeedTransports::class)->fake('ftps', new class($test) implements FeedTransport
        {
            public function __construct(private readonly ScheduledFeedsTest $test) {}

            public function upload(array $settings, string $name, string $content): string
            {
                return $this->test->received($settings, $name, $content);
            }
        });
    }

    /** @param array<string, mixed> $settings */
    public function received(array $settings, string $name, string $content): string
    {
        if ($this->serverDown) {
            throw new FeedDeliveryFailed('Couldn’t connect to ftp.example.com.au over FTPS.');
        }
        $this->uploads[] = ['settings' => $settings, 'name' => $name, 'content' => $content];

        return "Uploaded {$name}.";
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function listing(array $attributes = [], bool $photo = true, ?Agency $agency = null): Listing
    {
        $listing = Listing::factory()->create(['agency_id' => ($agency ?? $this->agency)->id, 'status' => ListingStatus::Active, 'listed_at' => now()->subDay(), 'headline' => 'Sunny home by the beach',
            'description' => str_repeat('Timber floors and a deck. ', 5), 'street_number' => '12', 'street_name' => 'Harbour St', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095',
            'price_mode' => 'exact', 'price_min' => 1000000, 'price_max' => null, 'latitude' => '-33.79', 'longitude' => '151.28', ...$attributes]);
        if ($photo) {
            $path = "listings/{$listing->public_id}/p1.jpg";
            app(MediaStore::class)->put($path, 'jpeg-bytes', 'image/jpeg');
            ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => MediaType::Photo, 'path' => $path, 'variant_paths' => ['large' => $path], 'position' => 1, 'is_hero' => true]);
        }

        return $listing;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function feed(array $data = []): ScheduledFeed
    {
        $this->actingAs($this->principal)->post('/agency/feeds', ['name' => 'Our website', 'format' => 'reaxml', 'statuses' => ['active', 'under_offer'], 'include_sold' => false,
            'schedule' => 'hourly', 'delivery' => 'pull', ...$data])->assertSessionHasNoErrors();

        return ScheduledFeed::query()->latest('id')->firstOrFail();
    }

    public function test_a_pull_feed_is_a_full_snapshot_that_leaves_out_broken_listings_and_explains_why(): void
    {
        $good = $this->listing();
        $this->listing(['street_number' => '14'], photo: false);
        $gone = $this->listing(['street_number' => '16', 'status' => ListingStatus::Withdrawn]);
        $old = $this->listing(['street_number' => '18', 'status' => ListingStatus::Withdrawn]);
        DB::table('listings')->where('id', $old->id)->update(['updated_at' => now()->subDays(40)]);
        $this->listing(['street_number' => '20'], agency: Agency::factory()->create());
        $feed = $this->feed();

        $run = app(ScheduledFeeds::class)->run($feed);
        $this->assertSame('ok', $run->result);
        $this->assertSame(2, $run->listings);
        $this->assertCount(1, $run->problems ?? []);
        $this->assertStringContainsString('photo', ($run->problems ?? [])[0]['problems'][0]);

        $xml = $this->get("/feeds/{$feed->pull_token}.xml")->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();
        $this->assertStringContainsString($good->public_id, (string) $xml);
        $this->assertStringContainsString($gone->public_id, (string) $xml);
        $this->assertStringNotContainsString($old->public_id, (string) $xml);
        $this->assertStringContainsString('status="withdrawn"', (string) $xml);

        $this->get("/feeds/{$feed->pull_token}.json")->assertNotFound();
        $this->actingAs($this->principal)->post("/agency/feeds/{$feed->id}/token")->assertSessionHasNoErrors();
        $this->get("/feeds/{$feed->pull_token}.xml")->assertNotFound();

        $this->actingAs($this->principal)->get('/agency/feeds')->assertInertia(fn (AssertableInertia $p) => $p->component('areas/agency/feeds')
            ->where('feeds.0.runs.0.listings', 2)->where('feeds.0.runs.0.problems.0.address', fn (string $a) => str_contains($a, 'Manly')));
    }

    public function test_json_feeds_carry_sold_results_only_with_disclosed_prices(): void
    {
        $this->listing(['status' => ListingStatus::Sold, 'sold_at' => now()->subDays(3), 'sold_price' => 1250000, 'sold_price_disclosed' => true]);
        $this->listing(['street_number' => '22', 'status' => ListingStatus::Sold, 'sold_at' => now()->subDays(3), 'sold_price' => 999000, 'sold_price_disclosed' => false]);
        $feed = $this->feed(['format' => 'json', 'include_sold' => true]);
        app(ScheduledFeeds::class)->run($feed);

        $json = $this->get("/feeds/{$feed->pull_token}.json")->assertOk()->json();
        $this->assertSame(2, $json['count']);
        $prices = array_column(array_column($json['listings'], 'price'), 'sold_price');
        $this->assertContains(1250000, $prices);
        $this->assertNotContains(999000, $prices);
    }

    public function test_juwai_feeds_use_us_dollars_and_leave_out_what_juwai_refuses(): void
    {
        DB::table('exchange_rates')->insert(['date' => now()->toDateString(), 'aud_usd' => 0.66, 'created_at' => now(), 'updated_at' => now()]);
        $this->listing(['new_dwelling' => true]); // foreign buyers can buy new homes (Sprint 18.5)
        $this->listing(['street_number' => '30', 'price_mode' => 'hidden']);
        $this->listing(['street_number' => '32', 'listing_type' => ListingType::Rental, 'rent_per_week' => 800, 'price_min' => null]);
        $feed = $this->feed(['format' => 'juwai', 'include_sold' => true]);
        $this->assertFalse($feed->filters['include_sold'] ?? true, 'Juwai feeds never carry sold homes');

        $run = app(ScheduledFeeds::class)->run($feed);
        $this->assertSame(1, $run->listings);
        $this->assertCount(2, $run->problems ?? []);
        $xml = (string) $this->get("/feeds/{$feed->pull_token}.xml")->getContent();
        $this->assertStringContainsString('<price>660000</price>', $xml);
        $this->assertStringContainsString('<currency>USD</currency>', $xml);
        $this->assertStringContainsString('<country>AU</country>', $xml);
    }

    public function test_uploads_by_ftps_with_photos_and_an_email_after_three_failures(): void
    {
        $this->listing();
        $feed = $this->feed(['name' => 'Office screens', 'delivery' => 'ftps', 'settings' => ['host' => 'ftp.example.com.au', 'username' => 'harbour', 'password' => 'secret', 'directory' => '/in', 'zip_images' => true]]);
        $this->actingAs($this->principal)->post('/agency/feeds', ['name' => 'X', 'format' => 'reaxml', 'schedule' => 'hourly', 'delivery' => 'ftps', 'settings' => ['host' => 'ftp.example.com.au']])
            ->assertSessionHasErrors('settings.host');

        app(ScheduledFeeds::class)->run($feed);
        $this->assertSame(['soldly-office-screens.xml', 'soldly-office-screens-images.zip'], array_column($this->uploads, 'name'));
        $this->assertSame('secret', $this->uploads[0]['settings']['password']);
        $this->assertStringStartsWith('PK', $this->uploads[1]['content']);

        // A blank password keeps the saved one; the page never shows it.
        $this->actingAs($this->principal)->put("/agency/feeds/{$feed->id}", ['name' => 'Office screens', 'format' => 'reaxml', 'schedule' => 'daily', 'delivery' => 'ftps',
            'settings' => ['host' => 'ftp.example.com.au', 'username' => 'harbour', 'password' => '']])->assertSessionHasNoErrors();
        $this->assertSame('secret', $feed->refresh()->settings['password'] ?? null);
        $this->actingAs($this->principal)->get('/agency/feeds')->assertInertia(fn (AssertableInertia $p) => $p->missing('feeds.0.server.password')->where('feeds.0.server.host', 'ftp.example.com.au'));

        $this->serverDown = true;
        foreach ([1, 2, 3] as $n) {
            $this->assertSame('failed', app(ScheduledFeeds::class)->run($feed->refresh())->result);
        }
        $this->assertSame('failing', $feed->refresh()->status);
        Notification::assertSentTo($this->principal, FeedFailing::class, fn (FeedFailing $n) => str_contains($n->reason, 'ftp.example.com.au'));

        $this->serverDown = false;
        app(ScheduledFeeds::class)->run($feed->refresh());
        $this->assertSame('active', $feed->refresh()->status);
        $this->assertSame(0, $feed->failures);
    }

    public function test_feeds_run_on_their_schedule_and_rates_come_from_the_reserve_bank(): void
    {
        $this->listing();
        $feed = $this->feed(['schedule' => 'daily']);
        $this->artisan('soldly:feeds:run')->assertSuccessful();
        $this->assertSame(1, $feed->runs()->count());
        $this->artisan('soldly:feeds:run')->assertSuccessful();
        $this->assertSame(1, $feed->runs()->count(), 'not due again until tomorrow');
        $this->travel(25)->hours();
        $this->artisan('soldly:feeds:run')->assertSuccessful();
        $this->assertSame(2, $feed->runs()->count());
        $this->travelBack();

        $this->actingAs($this->principal)->post("/agency/feeds/{$feed->id}/pause", ['paused' => true]);
        $this->get("/feeds/{$feed->pull_token}.xml")->assertNotFound();

        Http::fake([ExchangeRates::RBA_FEED => Http::response('<rss><item><cb:statistics><cb:exchangeRate><cb:observation><cb:value>0.6512</cb:value><cb:unit>AUD</cb:unit></cb:observation><cb:baseCurrency>AUD</cb:baseCurrency><cb:targetCurrency>USD</cb:targetCurrency></cb:exchangeRate></cb:statistics></item></rss>')]);
        $this->artisan('soldly:feeds:run --rates')->assertSuccessful();
        $this->assertEqualsWithDelta(0.6512, app(ExchangeRates::class)->audUsd(), 0.0001);
    }
}
