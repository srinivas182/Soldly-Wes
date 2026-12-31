<?php

namespace Tests\Feature\Listing;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\Credits\AiCredits;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Media\Enhance\PhotoEnhancer;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Marketing\Models\SellerPackage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Sprint 44.1: AI photo enhancement with the original kept and honest labels. */
class PhotoEnhanceTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'listing.autoenhance.key' => 'ae-test-key', 'listing.autoenhance.base' => 'https://ae.test']);
        $this->withoutMiddleware(ThrottleRequests::class);
        Storage::fake('local');
        $this->seller = User::factory()->create();
        $package = SellerPackage::query()->create(['slug' => 'premium-test', 'name' => 'Premium', 'summary' => 'Top', 'price_cents' => 99900, 'billing_note' => 'once', 'features' => ['x'], 'active' => true, 'photo_enhancements' => 2]);
        $this->listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'category' => PropertyCategory::Residential, 'seller_package_id' => $package->id]);
    }

    private function jpeg(int $shade, int $step = 40): string
    {
        $img = imagecreatetruecolor(1600, 1067);
        imagefill($img, 0, 0, (int) imagecolorallocate($img, $shade, $shade, $shade));
        for ($x = 0; $x < 1600; $x += $step) {
            imagefilledrectangle($img, $x, 0, $x + intdiv($step, 2), 500, (int) imagecolorallocate($img, 10, 10, 10));
        }
        ob_start();
        imagejpeg($img, null, 90);

        return (string) ob_get_clean();
    }

    private function photo(): ListingMedia
    {
        // A different photo each time: the same photo again is refused since Sprint 71.2.
        $step = 40 + 70 * ListingMedia::query()->count();
        $this->actingAs($this->seller)->post("/seller/listings/{$this->listing->public_id}/media", ['type' => 'photo', 'file' => UploadedFile::fake()->createWithContent('p.jpg', $this->jpeg(120, $step))], ['Accept' => 'application/json'])->assertOk();

        return ListingMedia::query()->latest('id')->firstOrFail();
    }

    private function fakeAutoenhance(string $finished = 'ready'): void
    {
        Http::fake([
            'ae.test/v3/images/' => Http::response(['image_id' => 'img_1', 'upload_url' => 'https://uploads.ae.test/put/img_1']),
            'uploads.ae.test/*' => Http::response('', 200),
            'ae.test/v3/images/img_1/enhanced*' => $finished === 'ready' ? Http::response($this->jpeg(220), 200, ['Content-Type' => 'image/jpeg']) : Http::response(['detail' => 'failed'], 422),
        ]);
    }

    public function test_a_touch_up_replaces_the_photo_keeps_the_original_and_needs_no_label(): void
    {
        $this->fakeAutoenhance();
        $photo = $this->photo();
        $before = $photo->variant_paths;

        $res = $this->postJson("/seller/listings/{$this->listing->public_id}/media/{$photo->id}/enhance", ['mode' => 'touch'])->assertOk();
        $photo->refresh();
        $this->assertSame('done', $photo->enhance_status);
        $this->assertSame($before, $photo->original_paths);
        $this->assertNotSame($before['original'], $photo->variant_paths['original']);
        $this->assertFalse($photo->is_digitally_altered);
        $this->assertSame(1, $this->listing->refresh()->photo_enhancements_used);
        Storage::disk('local')->assertExists('media/'.$before['original']);
        Http::assertSent(fn ($r) => $r->url() === 'https://ae.test/v3/images/' && $r['sky_replacement'] === false && $r['privacy'] === true && $r->hasHeader('x-api-key', 'ae-test-key'));
        $this->assertSame('done', $res->json('media.0.enhance.status'));

        $this->postJson("/seller/listings/{$this->listing->public_id}/media/{$photo->id}/original")->assertOk();
        $this->assertSame($before, $photo->refresh()->variant_paths);
        $this->assertNull($photo->enhance_status);
    }

    public function test_a_new_sky_is_always_labelled_until_the_original_is_used(): void
    {
        $this->fakeAutoenhance();
        $photo = $this->photo();
        $this->postJson("/seller/listings/{$this->listing->public_id}/media/{$photo->id}/enhance", ['mode' => 'change'])->assertOk();
        $this->assertTrue($photo->refresh()->is_digitally_altered);
        Http::assertSent(fn ($r) => $r->url() === 'https://ae.test/v3/images/' && $r['sky_replacement'] === true);

        $this->patchJson("/seller/listings/{$this->listing->public_id}/media/{$photo->id}", ['is_digitally_altered' => false])->assertStatus(422);
        $this->postJson("/seller/listings/{$this->listing->public_id}/media/{$photo->id}/original")->assertOk();
        $this->assertFalse($photo->refresh()->is_digitally_altered);
    }

    public function test_a_failed_enhancement_changes_nothing_and_gives_the_allowance_back(): void
    {
        $this->fakeAutoenhance('failed');
        $photo = $this->photo();
        $before = $photo->variant_paths;
        $this->postJson("/seller/listings/{$this->listing->public_id}/media/{$photo->id}/enhance", ['mode' => 'touch'])->assertOk();
        $photo->refresh();
        $this->assertSame(['failed', $before], [$photo->enhance_status, $photo->variant_paths]);
        $this->assertSame(0, $this->listing->refresh()->photo_enhancements_used);
    }

    public function test_sellers_are_limited_to_their_package_and_agencies_use_ai_credits(): void
    {
        $this->fakeAutoenhance();
        $a = $this->photo();
        $b = $this->photo();
        $c = $this->photo();
        foreach ([$a, $b] as $p) {
            $this->postJson("/seller/listings/{$this->listing->public_id}/media/{$p->id}/enhance", ['mode' => 'touch'])->assertOk();
        }
        $this->postJson("/seller/listings/{$this->listing->public_id}/media/{$c->id}/enhance", ['mode' => 'touch'])->assertStatus(422)->assertJsonPath('errors.enhance.0', 'You’ve used all 2 enhanced photos in your package.');

        // An agency listing: 4 AI credits a photo, given back if it fails.
        $agency = Agency::factory()->create();
        $agent = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        $listing = Listing::factory()->create(['agency_id' => $agency->id, 'lead_agent_id' => $agent->id]);
        $photo = ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => 'photo', 'disk' => 'local', 'path' => 'x/original.jpg', 'variant_paths' => ['original' => 'x/original.jpg', 'thumb' => 'x/thumb.jpg'], 'position' => 1]);
        Storage::disk('local')->put('media/x/original.jpg', $this->jpeg(100));
        $credits = app(AiCredits::class);
        $left = $credits->left($agency->id);
        app(PhotoEnhancer::class)->start($photo, 'touch', $agent);
        $this->assertSame($left - 4, $credits->left($agency->id));
        $this->assertSame(1, DB::table('agency_ai_credits')->where('agency_id', $agency->id)->where('source', 'photo_enhance')->count());
    }

    public function test_nothing_happens_without_the_integration(): void
    {
        config(['listing.autoenhance.key' => '']);
        Http::fake();
        $photo = $this->photo();
        $this->postJson("/seller/listings/{$this->listing->public_id}/media/{$photo->id}/enhance", ['mode' => 'touch'])->assertStatus(422);
        Http::assertNothingSent();
        $this->assertNull(app(PhotoEnhancer::class)->available() ? 'on' : null);
    }
}
