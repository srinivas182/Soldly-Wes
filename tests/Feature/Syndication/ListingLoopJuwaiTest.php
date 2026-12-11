<?php

namespace Tests\Feature\Syndication;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Buyer\Models\BuyerInvitation;
use App\Domain\Feeds\Transports\FeedDeliveryFailed;
use App\Domain\Feeds\Transports\FeedTransport;
use App\Domain\Feeds\Transports\FeedTransports;
use App\Domain\Inbox\Email\EnquiryTranslator;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Syndication\Connectors\ConnectorRegistry;
use App\Domain\Syndication\Connectors\JuwaiConnector;
use App\Domain\Syndication\Connectors\ListingLoopConnector;
use App\Domain\Syndication\Connectors\PortalUnavailable;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Jobs\SendToPortal;
use App\Domain\Syndication\Juwai\JuwaiPhotos;
use App\Domain\Syndication\ListingLoopPreviews;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Syndication\Reaxml\PortalChecks;
use App\Models\User;
use Database\Seeders\PortalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Sprint 13.5: Listing Loop (off-market and pre-market) and Juwai (buyers in China). */
class ListingLoopJuwaiTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    /** @var list<array{settings: array<string, mixed>, name: string, content: string}> */
    public array $uploads = [];

    public bool $ftpDown = false;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'syndication.listing_loop.api_key' => 'll-key', 'syndication.listing_loop.api_url' => 'https://api.listingloop.test/v1']);
        Storage::fake('local');
        Storage::fake('public');
        Notification::fake();
        Http::preventStrayRequests();
        $this->seed(PortalSeeder::class);
        Portal::query()->where('key', 'listingloop')->update(['directory_status' => 'ready']); // once the provider agreement is signed
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        DB::table('exchange_rates')->insert(['date' => now()->toDateString(), 'aud_usd' => 0.65, 'created_at' => now(), 'updated_at' => now()]);
        $test = $this;
        app(FeedTransports::class)->fake('ftps', new class($test) implements FeedTransport
        {
            public function __construct(private readonly ListingLoopJuwaiTest $test) {}

            public function upload(array $settings, string $name, string $content): string
            {
                if ($this->test->ftpDown) {
                    throw new FeedDeliveryFailed('Couldn’t connect to ftp.juwai.test over FTPS.');
                }
                $this->test->uploads[] = ['settings' => $settings, 'name' => $name, 'content' => $content];

                return "Uploaded {$name}.";
            }
        });
    }

    private static function jpeg(int $w, int $h): string
    {
        $image = imagecreatetruecolor($w, $h);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 30, 120, 200));
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }

    /** @param  array<string, mixed>  $attributes */
    private function listing(array $attributes = [], ?string $photo = null): Listing
    {
        $listing = Listing::factory()->create([
            'agency_id' => $this->agency->id, 'seller_id' => null, 'status' => ListingStatus::Active, 'category' => PropertyCategory::Residential, 'property_type' => 'house',
            'street_number' => '12', 'street_name' => 'Harbour St', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'latitude' => '-33.79', 'longitude' => '151.28',
            'headline' => 'Sunny home', 'description' => 'Three bedrooms close to the beach, with a north-facing deck.', 'price_mode' => 'exact', 'price_min' => 1500000, 'price_max' => null, ...$attributes,
        ]);
        $path = "listings/{$listing->public_id}/p1.jpg";
        app(MediaStore::class)->put($path, $photo ?? self::jpeg(1600, 1000), 'image/jpeg');
        ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => MediaType::Photo, 'path' => $path, 'variant_paths' => ['large' => $path], 'position' => 1, 'is_hero' => true, 'checks' => []]);

        return $listing;
    }

    /** @param  array<string, mixed>  $settings */
    private function connect(string $key, array $settings = []): void
    {
        AgencyPortalAccount::query()->withoutGlobalScopes()->create(['agency_id' => $this->agency->id, 'portal_id' => Portal::query()->where('key', $key)->value('id'), 'portal_agency_id' => 'HARB01', 'status' => 'connected', 'settings' => $settings]);
    }

    private function send(Listing $listing, string $key): ListingPortalState
    {
        $state = ListingPortalState::query()->firstOrCreate(['listing_id' => $listing->id, 'portal_id' => Portal::query()->where('key', $key)->value('id')], ['status' => PortalListingStatus::Queued]);
        $state->forceFill(['status' => PortalListingStatus::Queued])->save();
        try {
            app()->call([new SendToPortal($state->id), 'handle']);
        } catch (PortalUnavailable) {
            // retried by the queue; the state records what happened
        }

        return $state->fresh() ?? $state;
    }

    private function preview(Listing $listing): void
    {
        $buyer = User::factory()->create();
        BuyerInvitation::query()->create(['listing_id' => $listing->id, 'user_id' => $buyer->id, 'agency_id' => $this->agency->id, 'kind' => 'preview', 'score' => 90, 'token' => Str::random(32), 'sent_at' => now()]);
    }

    public function test_both_portals_use_their_own_connectors(): void
    {
        $this->assertInstanceOf(ListingLoopConnector::class, app(ConnectorRegistry::class)->for(Portal::query()->where('key', 'listingloop')->firstOrFail(), null));
        $this->assertInstanceOf(JuwaiConnector::class, app(ConnectorRegistry::class)->for(Portal::query()->where('key', 'juwai')->firstOrFail(), null));
        $this->assertSame('overseas', Portal::query()->where('key', 'juwai')->value('group'));

        config(['syndication.listing_loop.api_key' => null]);
        $this->assertFalse(app(ListingLoopConnector::class)->configured()); // "available soon" until the agreement is signed
    }

    public function test_an_off_market_listing_goes_to_listing_loop_and_comes_off_when_it_goes_live(): void
    {
        $this->connect('listingloop');
        Http::fake([
            'api.listingloop.test/v1/listings/*' => fn (Request $r) => $r->method() === 'PUT'
                ? Http::response(['url' => 'https://www.listingloop.com.au/property/123'], 200)
                : Http::response(null, 204),
        ]);
        $listing = $this->listing(['status' => ListingStatus::OffMarket]);

        $state = $this->send($listing, 'listingloop');
        $this->assertSame(PortalListingStatus::Live, $state->status);
        $this->assertSame('https://www.listingloop.com.au/property/123', $state->ad_url);
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->hasHeader('Authorization', 'Bearer ll-key') && $r->hasHeader('X-Agency-Id', 'HARB01')
            && $r['stage'] === 'off_market' && $r['listing']['headline'] === 'Sunny home' && ! isset($r['listing']['status']));
        $this->assertSame(ListingStatus::OffMarket, $listing->fresh()?->status); // never changed by sending

        $listing->forceFill(['status' => ListingStatus::Active])->save();
        $state = $this->send($listing, 'listingloop');
        $this->assertSame(PortalListingStatus::Removed, $state->status);
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/listings/soldly-'.$listing->public_id));
    }

    public function test_a_pre_market_preview_goes_to_listing_loop_but_never_to_the_main_portals(): void
    {
        $this->connect('listingloop');
        $this->connect('homely');
        Http::fake(['api.listingloop.test/*' => Http::response(['url' => 'https://www.listingloop.com.au/property/9'])]);
        $listing = $this->listing(['status' => ListingStatus::Draft]);
        $this->assertFalse(ListingLoopConnector::eligible($listing)); // a draft alone stays private

        $this->preview($listing);
        $this->assertTrue(app(ListingLoopPreviews::class)->queue($listing));

        $state = ListingPortalState::query()->where('listing_id', $listing->id)->sole();
        $this->assertSame('listingloop', $state->portal?->key);
        $this->assertSame(PortalListingStatus::Live, $state->status);
        Http::assertSent(fn (Request $r) => $r['stage'] === 'pre_market');
    }

    public function test_previews_wait_for_the_agency_to_connect_listing_loop(): void
    {
        $listing = $this->listing(['status' => ListingStatus::Draft]);
        $this->preview($listing);
        $this->assertFalse(app(ListingLoopPreviews::class)->queue($listing));
        $this->assertSame(0, ListingPortalState::query()->count());
    }

    public function test_listing_loop_problems_are_shown_in_plain_english(): void
    {
        $this->connect('listingloop');
        Http::fake(['api.listingloop.test/*' => Http::sequence()->push(['message' => 'Land size is required.'], 422)->push(null, 401)->push(null, 503)]);
        $listing = $this->listing(['status' => ListingStatus::OffMarket]);

        $this->assertSame('Listing Loop refused it: Land size is required.', $this->send($listing, 'listingloop')->last_error);
        $this->assertStringContainsString('doesn’t recognise your agency ID', (string) $this->send($listing, 'listingloop')->last_error);
        $state = $this->send($listing, 'listingloop');
        $this->assertSame([PortalListingStatus::Queued, 'Listing Loop is busy; trying again shortly.'], [$state->status, $state->last_error]); // retried
    }

    public function test_listing_loop_still_needs_the_compliance_checks(): void
    {
        $this->connect('listingloop');
        Http::fake();
        $listing = $this->listing(['status' => ListingStatus::OffMarket, 'headline' => '']);
        $state = $this->send($listing, 'listingloop');
        $this->assertSame(PortalListingStatus::Queued, $state->status);
        $this->assertContains('headline', array_column($state->problems ?? [], 'key'));
        Http::assertNothingSent();
    }

    public function test_juwai_gets_the_agencys_whole_file_in_us_dollars_with_4_3_photos(): void
    {
        $this->connect('juwai', ['ftp' => ['host' => 'ftp.juwai.test', 'username' => 'harbour', 'password' => 'pw', 'directory' => '/in']]);
        $other = $this->listing(['price_min' => 900000]);
        $this->send($other, 'juwai');
        $listing = $this->listing();

        $state = $this->send($listing, 'juwai');
        $this->assertSame(PortalListingStatus::Live, $state->status);
        $this->assertSame('Sent to Juwai at US$975,000 (A$1,500,000 at the Reserve Bank rate of 0.65). Juwai shows it within a day, translated into Chinese.',
            DB::table('portal_deliveries')->where('listing_id', $listing->id)->latest('id')->value('message')); // the conversion, shown to the agent
        $upload = end($this->uploads);
        $this->assertNotFalse($upload);
        $this->assertSame(['ftp.juwai.test', JuwaiConnector::FILE], [$upload['settings']['host'], $upload['name']]);
        $this->assertSame(2, preg_match_all('/<listing[ >]/', $upload['content'])); // both of the agency's Juwai listings, every time

        $media = ListingMedia::query()->where('listing_id', $listing->id)->sole();
        $juwai = $media->variant_paths['juwai'] ?? null;
        $this->assertNotNull($juwai);
        $size = getimagesizefromstring((string) app(MediaStore::class)->get($juwai));
        $this->assertSame([1333, 1000], [$size[0] ?? 0, $size[1] ?? 0]); // middle 4:3 of 1600 × 1000
        $this->assertSame("listings/{$listing->public_id}/p1.jpg", $media->path); // original kept

        // Sold: the file goes again without it.
        $listing->forceFill(['status' => ListingStatus::Sold])->save();
        $state = $this->send($listing, 'juwai');
        $this->assertSame(1, preg_match_all('/<listing[ >]/', end($this->uploads)['content']));
    }

    public function test_juwai_photo_crops(): void
    {
        $this->assertNull(JuwaiPhotos::crop(self::jpeg(900, 500))); // 4:3 would be 666 × 500: too small
        $this->assertNull(JuwaiPhotos::crop('not an image'));
        $size = getimagesizefromstring((string) JuwaiPhotos::crop(self::jpeg(1000, 1500)));
        $this->assertSame([1000, 750], [$size[0] ?? 0, $size[1] ?? 0]);
        $size = getimagesizefromstring((string) JuwaiPhotos::crop(self::jpeg(4000, 3000)));
        $this->assertSame([1600, 1200], [$size[0] ?? 0, $size[1] ?? 0]);
    }

    public function test_juwai_needs_ftp_details_a_visible_price_and_a_big_enough_photo(): void
    {
        $this->connect('juwai');
        $listing = $this->listing();
        $this->assertStringContainsString('Add your Juwai FTP details', (string) $this->send($listing, 'juwai')->last_error);

        AgencyPortalAccount::query()->withoutGlobalScopes()->sole()->forceFill(['settings' => ['ftp' => ['host' => 'ftp.juwai.test']]])->save();
        $hidden = $this->listing(['price_mode' => 'hidden']);
        $problems = app(PortalChecks::class)->for($hidden, Portal::query()->where('key', 'juwai')->firstOrFail());
        $this->assertContains('juwai_price', array_column($problems, 'key'));
        $this->assertSame('price', collect($problems)->firstWhere('key', 'juwai_price')['fix'] ?? null);
        $this->assertSame(PortalListingStatus::Queued, $this->send($hidden, 'juwai')->status); // held until a range is shown

        $small = $this->listing([], self::jpeg(640, 480));
        $st = $this->send($small, 'juwai');
        $this->assertStringContainsString('800 × 600', (string) $st->last_error);

        $this->ftpDown = true;
        $state = $this->send($listing, 'juwai');
        $this->assertSame([PortalListingStatus::Queued, 'Couldn’t connect to ftp.juwai.test over FTPS.'], [$state->status, $state->last_error]);
    }

    public function test_the_daily_refresh_sends_each_agencys_file_once(): void
    {
        $this->connect('juwai', ['ftp' => ['host' => 'ftp.juwai.test']]);
        $this->send($this->listing(), 'juwai');
        $this->send($this->listing(), 'juwai');
        $this->uploads = [];

        $this->artisan('soldly:juwai:refresh')->expectsOutput('Juwai files queued for 1 agencies.')->assertSuccessful();
        $this->assertCount(1, $this->uploads);
    }

    public function test_chinese_enquiries_get_an_english_translation_under_the_original(): void
    {
        $this->assertTrue(EnquiryTranslator::needsTranslation('请问这套房子还在出售吗？'));
        $this->assertFalse(EnquiryTranslator::needsTranslation('Is it still for sale? 谢谢'));

        $this->app->instance(AiClient::class, (new FakeAiClient)->push('Is this house still for sale? Can I inspect on Saturday?'));
        $this->assertSame("请问这套房子还在出售吗？周六可以看房吗？\n\nIn English (translated by SoldSolo's assistant):\nIs this house still for sale? Can I inspect on Saturday?",
            app(EnquiryTranslator::class)->withTranslation('请问这套房子还在出售吗？周六可以看房吗？'));
        $this->assertSame('What are the strata fees?', app(EnquiryTranslator::class)->withTranslation('What are the strata fees?'));
    }
}
