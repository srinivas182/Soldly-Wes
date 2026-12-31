<?php

namespace Tests\Feature\Listing;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Media\ImageProcessor;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Media\SpacesMediaStore;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ListingMediaTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        Storage::fake('local');
        $this->seller = User::factory()->create();
        $this->listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'state' => 'VIC']);
    }

    /** A JPEG with a picture that has edges (so it is not "blurry"), optionally with an EXIF orientation and GPS-looking data. */
    private function jpeg(int $w, int $h, ?int $orientation = null, int $brightness = 200, int $step = 20): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, (int) imagecolorallocate($img, $brightness, $brightness, $brightness));
        $dark = (int) imagecolorallocate($img, 10, 10, 10);
        for ($x = 0; $x < $w; $x += $step) {
            imagefilledrectangle($img, $x, 0, $x + intdiv($step, 2) - 1, $h, $dark);
        }
        if ($brightness < 50) {
            imagefill($img, 0, 0, (int) imagecolorallocate($img, $brightness, $brightness, $brightness));
        }
        ob_start();
        imagejpeg($img, null, 90);
        $bytes = (string) ob_get_clean();

        if ($orientation === null) {
            return $bytes;
        }

        // APP1 Exif segment: one IFD entry (Orientation) and a fake GPS marker string.
        $tiff = 'II*'."\0".pack('V', 8).pack('v', 1).pack('vvVv', 0x0112, 3, 1, $orientation)."\0\0".pack('V', 0).'GPSLatitude-33.8';
        $app1 = "Exif\0\0".$tiff;

        return "\xFF\xD8\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($bytes, 2);
    }

    private function upload(string $type, UploadedFile $file, array $extra = [])
    {
        return $this->actingAs($this->seller)->post("/seller/listings/{$this->listing->public_id}/media", ['type' => $type, 'file' => $file, ...$extra], ['Accept' => 'application/json']);
    }

    public function test_photos_are_resized_turned_upright_and_stripped_of_metadata(): void
    {
        $original = $this->jpeg(1600, 1200, orientation: 6);
        $this->assertStringContainsString('GPSLatitude', $original);

        $this->upload('photo', UploadedFile::fake()->createWithContent('kitchen.jpg', $original))->assertOk()
            ->assertJsonPath('media.0.is_hero', true)
            ->assertJsonPath('media.0.width', 1200)    // turned upright
            ->assertJsonPath('media.0.height', 1600);

        $media = ListingMedia::query()->sole();
        $this->assertSame(['original', 'large', 'medium', 'thumb'], array_keys($media->variant_paths ?? []));
        $stored = app(MediaStore::class)->get($media->variant_paths['original']);
        $this->assertNotNull($stored);
        $this->assertStringNotContainsString('GPSLatitude', (string) $stored);
        $this->assertStringNotContainsString('Exif', (string) $stored);
        [$tw, $th] = getimagesizefromstring((string) app(MediaStore::class)->get($media->variant_paths['thumb']));
        $this->assertSame(400, max($tw, $th));
        $this->assertSame([['key' => 'portrait', 'message' => 'Portrait photo. Landscape photos fill the portal galleries better.']], $media->checks);
        $this->assertSame('kitchen.jpg', $media->original_name);
    }

    public function test_photo_checks_flag_small_dark_and_blurry_photos(): void
    {
        $checks = app(ImageProcessor::class)->process($this->jpeg(800, 600))['checks'];
        $this->assertSame(['small'], array_column($checks, 'key'));

        $checks = app(ImageProcessor::class)->process($this->jpeg(1600, 1200, brightness: 20))['checks'];
        $this->assertContains('dark', array_column($checks, 'key'));

        $flat = imagecreatetruecolor(1600, 1200);
        imagefill($flat, 0, 0, (int) imagecolorallocate($flat, 180, 170, 160));
        ob_start();
        imagejpeg($flat);
        $checks = app(ImageProcessor::class)->process((string) ob_get_clean())['checks'];
        $this->assertSame(['blurry'], array_column($checks, 'key'));

        $this->assertSame([], app(ImageProcessor::class)->process($this->jpeg(1600, 1200))['checks']);
    }

    public function test_files_that_are_not_photos_are_refused(): void
    {
        $this->upload('photo', UploadedFile::fake()->createWithContent('fake.jpg', 'not an image'))->assertStatus(422)->assertJsonValidationErrors('file');
        $this->upload('photo', UploadedFile::fake()->create('plan.pdf', 10, 'application/pdf'))->assertStatus(422);
        $this->assertSame(0, ListingMedia::query()->count());
    }

    public function test_photo_limit_order_cover_captions_and_removal(): void
    {
        config(['listing.media.max_photos' => 3]);
        foreach ([1, 2, 3] as $i) {
            // Different photos each time: the same photo again is refused since Sprint 71.2.
            $this->upload('photo', UploadedFile::fake()->createWithContent("p{$i}.jpg", $this->jpeg(1600, 1200, step: 20 + 60 * $i)))->assertOk();
        }
        $this->upload('photo', UploadedFile::fake()->createWithContent('p4.jpg', $this->jpeg(1600, 1200, step: 300)))
            ->assertStatus(422)->assertJsonPath('errors.file.0', 'You can add up to 3 photos. Remove one to add another.');

        [$a, $b, $c] = ListingMedia::query()->orderBy('position')->pluck('id')->all();
        $base = "/seller/listings/{$this->listing->public_id}/media";
        $this->actingAs($this->seller)->putJson("{$base}/order", ['type' => 'photo', 'ids' => [$c, $a, $b]])->assertOk()
            ->assertJsonPath('media.0.id', $c)->assertJsonPath('media.0.is_hero', true);
        $this->assertFalse(ListingMedia::query()->find($a)?->is_hero);

        $this->actingAs($this->seller)->patchJson("{$base}/{$a}", ['caption' => 'Kitchen', 'is_digitally_altered' => true])->assertOk();
        $this->assertTrue(ListingMedia::query()->find($a)?->is_digitally_altered);

        $paths = ListingMedia::query()->find($c)?->variant_paths ?? [];
        $this->actingAs($this->seller)->deleteJson("{$base}/{$c}")->assertOk();
        Storage::disk('local')->assertMissing('media/'.$paths['thumb']);
        $this->assertTrue(ListingMedia::query()->find($a)?->is_hero); // the next photo becomes the cover
    }

    public function test_floor_plans_documents_and_links(): void
    {
        $this->upload('floor_plan', UploadedFile::fake()->createWithContent('plan.pdf', "%PDF-1.4\nplan"))->assertOk();
        $plan = ListingMedia::query()->where('type', MediaType::FloorPlan->value)->sole();
        $this->assertSame('application/pdf', $plan->mime_type);

        $this->upload('document', UploadedFile::fake()->createWithContent('section32.pdf', "%PDF-1.4\ns32"), ['doc_kind' => 'disclosure', 'visibility' => 'on_request'])->assertOk();
        // The agent price guide must be a PDF (Sprint 67.1).
        $this->upload('document', UploadedFile::fake()->createWithContent('guide.jpg', $this->jpeg(40, 30)), ['doc_kind' => 'price_guide'])
            ->assertStatus(422)->assertJsonPath('errors.file.0', 'The agent price guide must be a PDF.');
        $this->upload('document', UploadedFile::fake()->createWithContent('guide.pdf', "%PDF-1.4\nguide"), ['doc_kind' => 'price_guide'])->assertOk();
        $this->assertSame(2, ListingMedia::query()->where('type', MediaType::Document->value)->count());

        $base = "/seller/listings/{$this->listing->public_id}/media/links";
        $this->actingAs($this->seller)->postJson($base, ['type' => 'video', 'url' => 'https://example.com/video'])->assertStatus(422)->assertJsonValidationErrors('url');
        $this->actingAs($this->seller)->postJson($base, ['type' => 'video', 'url' => 'https://www.youtube.com/watch?v=abc'])->assertOk();
        $this->actingAs($this->seller)->postJson($base, ['type' => 'video', 'url' => 'https://vimeo.com/123'])->assertOk();
        $this->assertSame('https://vimeo.com/123', ListingMedia::query()->where('type', MediaType::Video->value)->sole()->url);
        $this->actingAs($this->seller)->postJson($base, ['type' => 'virtual_tour', 'url' => 'http://tour.example'])->assertStatus(422);
    }

    public function test_files_are_served_only_through_signed_links(): void
    {
        $this->upload('photo', UploadedFile::fake()->createWithContent('p.jpg', $this->jpeg(1600, 1200)))->assertOk();
        $media = ListingMedia::query()->sole();

        $this->actingAs($this->seller)->get("/seller/listings/{$this->listing->public_id}/edit")->assertInertia(fn (AssertableInertia $page) => $page
            ->has('media', 1)
            ->where('mediaLimits.max_photos', 50));

        $url = app(MediaStore::class)->url($media->variant_paths['thumb']);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get('/media/'.$media->variant_paths['thumb'])->assertForbidden();
        $this->get(str_replace('thumb.jpg', 'original.jpg', $url))->assertForbidden(); // the signature covers the path
    }

    public function test_only_editors_can_change_media(): void
    {
        $this->listing->moveTo(ListingStatus::PendingApproval);
        $this->upload('photo', UploadedFile::fake()->createWithContent('p.jpg', $this->jpeg(1600, 1200)))->assertForbidden();
    }

    public function test_spaces_store_signs_requests_for_the_sydney_region(): void
    {
        Http::fake(['*' => Http::response('', 200)]);
        $store = new SpacesMediaStore('soldly-media', 'syd1', 'DO_KEY', 'DO_SECRET');

        $store->put('listings/x/photo one.jpg', 'bytes', 'image/jpeg');

        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT'
            && $r->url() === 'https://soldly-media.syd1.digitaloceanspaces.com/listings/x/photo%20one.jpg'
            && str_contains($r->header('authorization')[0] ?? '', 'Credential=DO_KEY/')
            && str_contains($r->header('authorization')[0] ?? '', '/syd1/s3/aws4_request')
            && ($r->header('x-amz-acl')[0] ?? null) === 'private');

        $url = $store->url('listings/x/a.jpg', 10);
        $this->assertStringStartsWith('https://soldly-media.syd1.digitaloceanspaces.com/listings/x/a.jpg?X-Amz-Algorithm=AWS4-HMAC-SHA256', $url);
        $this->assertStringContainsString('X-Amz-Expires=600', $url);
    }
}
