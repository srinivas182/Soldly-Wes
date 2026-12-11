<?php

namespace Tests\Feature\Listing;

use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Media\TourLinks;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Listing\Reels\FfmpegReelRenderer;
use App\Domain\Listing\Reels\ListingReel;
use App\Domain\Listing\Reels\ListingReels;
use App\Domain\Listing\Reels\MakeListingReel;
use App\Domain\Listing\Reels\ReelRenderer;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Syndication\Reaxml\ReaxmlExporter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** Sprint 16.4: listing reels, 3D tours and walkthrough videos. */
class ListingReelTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    /** @var list<array<string, mixed>> */
    public array $plans = [];

    public bool $fail = false;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.platform' => 'localhost']);
        Storage::fake('local');
        Storage::fake('public');
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house', 'primary_color' => '#1F5C4A']);
        $this->seller = User::factory()->create();
        $test = $this;
        $this->app->instance(ReelRenderer::class, new class($test) implements ReelRenderer
        {
            public function __construct(private readonly ListingReelTest $test) {}

            public function available(): bool
            {
                return true;
            }

            public function render(array $plan): array
            {
                if ($this->test->fail) {
                    throw new RuntimeException('ffmpeg failed');
                }
                $this->test->plans[] = $plan;

                return ['video' => 'VIDEO-'.str_repeat('x', 994), 'poster' => 'POSTER', 'seconds' => 21.5];
            }
        });
    }

    private function jpeg(int $colour, int $w = 640, int $h = 480): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, $colour);
        ob_start();
        imagejpeg($im);

        return (string) ob_get_clean();
    }

    /** @param  array<string, mixed>  $attributes */
    private function listing(array $attributes = [], int $photos = 3): Listing
    {
        $listing = Listing::factory()->create([
            'agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'listing_type' => ListingType::Sale,
            'category' => PropertyCategory::Residential, 'property_type' => 'house', 'street_number' => '12', 'street_name' => 'Harbour St',
            'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'display_street_address' => true, 'headline' => 'Sunny home near the beach',
            'bedrooms' => 3, 'bathrooms' => 2, 'car_spaces' => 1, 'price_mode' => 'exact', 'price_min' => 1500000, 'price_max' => null, 'features' => ['swimming_pool'], ...$attributes,
        ]);
        $store = app(MediaStore::class);
        for ($i = 1; $i <= $photos; $i++) {
            $path = "listings/{$listing->public_id}/p{$i}/large.jpg";
            $store->put($path, $this->jpeg(0x336699 + $i * 0x101010), 'image/jpeg');
            ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => MediaType::Photo, 'path' => $path, 'variant_paths' => ['large' => $path, 'medium' => $path], 'position' => $i, 'is_hero' => $i === 1]);
        }

        return $listing;
    }

    public function test_reels_are_made_from_the_photos_and_facts_and_remade_when_the_price_changes(): void
    {
        $listing = $this->listing();
        $at = now()->addDays(4)->setTime(10, 0);
        Inspection::query()->create(['listing_id' => $listing->id, 'type' => InspectionType::OpenHome, 'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(30)]);
        $reels = app(ListingReels::class);
        $this->assertTrue($reels->due($listing));

        Queue::fake();
        $this->artisan('soldly:reels')->expectsOutputToContain('Reels queued: 1.')->assertSuccessful();
        Queue::assertPushed(MakeListingReel::class, fn (MakeListingReel $job) => $job->listingId === $listing->id);

        (new MakeListingReel($listing->id))->handle($reels);
        $reel = ListingReel::query()->sole();
        $this->assertSame('ready', $reel->status);
        $this->assertSame('VIDEO-', substr((string) app(MediaStore::class)->get((string) $reel->path), 0, 6));
        $plan = $this->plans[0];
        $this->assertCount(3, $plan['photos']);
        $this->assertSame('Sunny home near the beach', $plan['captions'][0]);
        $this->assertSame('3 beds · 2 baths · 1 car', $plan['captions'][1]);
        $this->assertSame('$1,500,000', $plan['captions'][2]);
        $this->assertStringStartsWith('12 Harbour St', $plan['end'][0]);
        $this->assertStringStartsWith('Open home ', $plan['end'][2]);
        $this->assertSame('#1F5C4A', strtoupper($plan['colour']));
        $this->assertSame(6.0, $plan['seconds_per_photo']);
        $this->assertSame([1080, 1920], [$plan['width'], $plan['height']]);

        // Nothing changed: not remade.
        $this->assertFalse($reels->due($listing->fresh() ?? $listing));
        Queue::fake();
        $this->artisan('soldly:reels')->expectsOutputToContain('Reels queued: 0.')->assertSuccessful();

        $old = (string) $reel->path;
        $listing->forceFill(['price_min' => 1400000])->save();
        $this->assertTrue($reels->due($listing->fresh() ?? $listing));
        $reels->make($listing->fresh() ?? $listing);
        $this->assertSame('$1,400,000', $this->plans[1]['captions'][2]);
        $this->assertNotSame($old, $reel->fresh()?->path);
        $this->assertNull(app(MediaStore::class)->get($old)); // the old file is gone
    }

    public function test_listings_without_enough_photos_or_not_live_get_no_reel_and_failures_are_kept(): void
    {
        $reels = app(ListingReels::class);
        $this->assertNull($reels->fingerprint($this->listing([], photos: 1)));
        $this->assertNull($reels->fingerprint($this->listing(['status' => ListingStatus::Sold])));
        $this->assertNull($reels->make($this->listing(['status' => ListingStatus::Draft])));

        $this->fail = true;
        $reel = $reels->make($this->listing());
        $this->assertSame('failed', $reel?->status);
        $this->assertStringContainsString('try again within the hour', (string) $reel?->error);
        $this->assertSame(1, ListingReel::query()->count());
    }

    public function test_the_reel_shows_on_the_listing_page_and_the_owner_can_download_it(): void
    {
        $listing = $this->listing();
        $reel = app(ListingReels::class)->make($listing);
        $this->assertNotNull($reel);

        $page = app(PublicListings::class)->page($listing);
        $this->assertSame("/listing-reels/{$listing->public_id}/{$reel->version()}.mp4", $page['reel']['video']);

        $url = "http://homes.soldly.test/listing-reels/{$listing->public_id}/{$reel->version()}.mp4";
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'video/mp4')->assertHeader('Accept-Ranges', 'bytes');
        $partial = $this->get($url, ['Range' => 'bytes=0-5']);
        $partial->assertStatus(206)->assertHeader('Content-Range', 'bytes 0-5/1000');
        $this->assertSame('VIDEO-', $partial->getContent());
        $this->get($url, ['Range' => 'bytes=5000-'])->assertStatus(416);
        $this->get("http://homes.soldly.test/listing-reels/{$listing->public_id}/{$reel->version()}.jpg")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get("http://homes.soldly.test/listing-reels/{$listing->public_id}/0000000000000000.mp4")->assertNotFound();

        $json = $this->actingAs($this->seller)->getJson("/seller/listings/{$listing->public_id}/marketing")->assertOk()->json('reel');
        $this->assertSame('ready', $json['status']);
        $this->assertFalse($json['due']);
        $this->get($json['download'])->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="manly-reel.mp4"');
        $this->get("/reels/{$reel->id}.mp4")->assertForbidden(); // unsigned

        $listing->forceFill(['status' => ListingStatus::Withdrawn])->save();
        $this->get($url)->assertNotFound();
    }

    public function test_the_owner_can_ask_for_the_reel_now(): void
    {
        Queue::fake();
        $listing = $this->listing();
        $this->actingAs($this->seller)->postJson("/seller/listings/{$listing->public_id}/marketing/reel")->assertOk()->assertJsonPath('reel.status', 'pending');
        Queue::assertPushed(MakeListingReel::class);
        $this->actingAs($this->seller)->postJson('/seller/listings/'.$this->listing([], photos: 1)->public_id.'/marketing/reel')->assertStatus(422);
        $this->actingAs(User::factory()->create())->postJson("/seller/listings/{$listing->public_id}/marketing/reel")->assertForbidden();
    }

    public function test_tours_and_walkthroughs(): void
    {
        $this->assertSame('https://my.matterport.com/show/?m=SxQL3iGyoDo&play=0&qs=1', TourLinks::tour('https://my.matterport.com/show/?m=SxQL3iGyoDo')['embed'] ?? null);
        $this->assertSame('https://unbranded.youriguide.com/embed/12_main_st_manly/', TourLinks::tour('https://unbranded.youriguide.com/12_main_st_manly/?page=tour')['embed'] ?? null);
        $this->assertSame('https://youriguide.com/embed/12_main_st_manly/', TourLinks::tour('https://youriguide.com/embed/12_main_st_manly/')['embed'] ?? null);
        $this->assertNull(TourLinks::tour('https://tours.example.com/123'));
        $this->assertSame('https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg', TourLinks::video('https://youtu.be/dQw4w9WgXcQ')['cover'] ?? null);
        $this->assertStringContainsString('cc_load_policy=1', TourLinks::video('https://www.youtube.com/watch?v=dQw4w9WgXcQ')['embed'] ?? '');

        $listing = $this->listing(['status' => ListingStatus::Draft]); // live listings change through the studio's review
        $base = "/seller/listings/{$listing->public_id}/media/links";
        $this->actingAs($this->seller)->postJson($base, ['type' => 'virtual_tour', 'url' => 'https://my.matterport.com/show/'])->assertJsonValidationErrors(['url' => 'Matterport share link']);
        $this->actingAs($this->seller)->postJson($base, ['type' => 'virtual_tour', 'url' => 'https://my.matterport.com/show/?m=SxQL3iGyoDo'])->assertOk();
        $this->actingAs($this->seller)->postJson($base, ['type' => 'video', 'url' => 'https://youtu.be/dQw4w9WgXcQ'])->assertOk();

        $listing->forceFill(['status' => ListingStatus::Active])->save();
        $page = app(PublicListings::class)->page($listing->fresh() ?? $listing);
        $this->assertSame('matterport', $page['tour_embed']['provider']);
        $this->assertSame('youtube', $page['video_player']['provider']);
        $this->assertStringContainsString('<externalLink href="https://my.matterport.com/show/?m=SxQL3iGyoDo"/>', app(ReaxmlExporter::class)->document([$listing->fresh() ?? $listing], null));

        // Other tour sites still work, as a link.
        $listing->forceFill(['status' => ListingStatus::Draft])->save();
        $this->actingAs($this->seller)->postJson($base, ['type' => 'virtual_tour', 'url' => 'https://tours.example.com/123'])->assertOk();
        $this->assertNull(app(PublicListings::class)->page($listing->fresh() ?? $listing)['tour_embed']);
    }

    public function test_ffmpeg_makes_a_real_vertical_reel_without_sound(): void
    {
        $renderer = new FfmpegReelRenderer;
        if (! $renderer->available() || Process::run(['ffprobe', '-version'])->failed()) {
            $this->markTestSkipped('ffmpeg is not installed here.');
        }
        $logo = imagecreatetruecolor(200, 80);
        ob_start();
        imagepng($logo);
        $png = (string) ob_get_clean();

        $out = $renderer->render([
            'photos' => [$this->jpeg(0x884422), $this->jpeg(0x224488, 480, 640)], 'captions' => ['A 100% sunny "home"', '3 beds · 2 baths'],
            'end' => ['12 Harbour St, Manly', '$1,500,000', 'SoldSolo'], 'colour' => '#1F5C4A', 'text' => '#FFFFFF', 'logo' => $png,
            'seconds_per_photo' => 1.0, 'end_seconds' => 1.0, 'width' => 216, 'height' => 384, 'fps' => 10,
        ]);
        $this->assertSame(3.0, $out['seconds']);
        $this->assertSame('ftyp', substr($out['video'], 4, 4));
        $this->assertSame("\xFF\xD8", substr($out['poster'], 0, 2));

        $file = tempnam(sys_get_temp_dir(), 'reel').'.mp4';
        file_put_contents($file, $out['video']);
        $probe = json_decode(Process::run(['ffprobe', '-v', 'error', '-show_streams', '-show_format', '-of', 'json', $file])->output(), true);
        unlink($file);
        $this->assertSame(['video'], array_column($probe['streams'], 'codec_type'));
        $this->assertSame([216, 384], [$probe['streams'][0]['width'], $probe['streams'][0]['height']]);
        $this->assertEqualsWithDelta(3.0, (float) $probe['format']['duration'], 0.25);
    }
}
