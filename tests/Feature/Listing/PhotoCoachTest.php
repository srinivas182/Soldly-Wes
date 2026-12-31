<?php

namespace Tests\Feature\Listing;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Media\ImageProcessor;
use App\Domain\Listing\Media\PhotoCoach;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Listing\Score\ListingScore;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhotoCoachTest extends TestCase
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
        $this->listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'category' => PropertyCategory::Residential, 'bedrooms' => 3, 'display_street_address' => true]);
    }

    /** A JPEG with stripes, so it is sharp; $seed changes the pattern. */
    private function jpeg(int $w, int $h, int $seed = 20): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, (int) imagecolorallocate($img, 200, 200, 200));
        $dark = (int) imagecolorallocate($img, 10, 10, 10);
        for ($x = 0; $x < $w; $x += $seed) {
            imagefilledrectangle($img, $x, 0, $x + (int) ($seed / 2), (int) ($h * ($x / $w)), $dark);
        }
        ob_start();
        imagejpeg($img, null, 90);

        return (string) ob_get_clean();
    }

    private function upload(string $bytes, string $name = 'p.jpg')
    {
        return $this->actingAs($this->seller)->post("/seller/listings/{$this->listing->public_id}/media", ['type' => 'photo', 'file' => UploadedFile::fake()->createWithContent($name, $bytes)], ['Accept' => 'application/json']);
    }

    private function fakeAi(string ...$replies): FakeAiClient
    {
        $fake = new FakeAiClient(array_values($replies));
        $this->app->instance(AiClient::class, $fake);

        return $fake;
    }

    private function photo(string $room, int $position, array $checks = [], bool $hero = false): ListingMedia
    {
        return ListingMedia::query()->create(['listing_id' => $this->listing->id, 'type' => MediaType::Photo, 'path' => "{$room}{$position}.jpg", 'position' => $position, 'is_hero' => $hero, 'room' => $room, 'checks' => $checks, 'coached_at' => now()]);
    }

    public function test_photos_are_checked_against_the_portal_sizes_and_shape(): void
    {
        $keys = fn (string $bytes) => array_column(app(ImageProcessor::class)->process($bytes)['checks'], 'key');

        $this->assertSame(['too_small'], $keys($this->jpeg(640, 480)));
        $this->assertSame(['small'], $keys($this->jpeg(1200, 900)));
        $this->assertSame(['ratio'], $keys($this->jpeg(3200, 1300)));
        $this->assertSame([], $keys($this->jpeg(1600, 1200)));
    }

    public function test_the_same_shot_is_spotted_and_different_shots_are_not(): void
    {
        $images = app(ImageProcessor::class);
        $a = $images->process($this->jpeg(1600, 1200))['phash'];
        $resized = $images->process($this->jpeg(2000, 1500))['phash'];
        $other = $images->process($this->jpeg(1600, 1200, seed: 300))['phash'];

        $this->assertSame(16, strlen($a));
        $this->assertLessThanOrEqual(6, ImageProcessor::distance($a, $resized));
        $this->assertGreaterThan(6, ImageProcessor::distance($a, $other));

        $this->upload($this->jpeg(1600, 1200))->assertOk();
        // Sprint 71.2 (Wes's minutes): the same photo again is refused, not kept with a warning.
        $this->upload($this->jpeg(1600, 1200), 'again.jpg')->assertStatus(422)
            ->assertJsonValidationErrors(['file' => 'You already have this photo (photo 1). Choose a different photo or angle.']);
        $this->assertSame(1, $this->listing->media()->count());
        // A different shot goes in.
        $this->upload($this->jpeg(1600, 1200, seed: 300), 'other.jpg')->assertOk();
        $this->assertSame(2, $this->listing->media()->count());
    }

    public function test_the_front_of_the_property_becomes_the_cover_until_the_seller_orders_the_photos(): void
    {
        // Sprint 71.2 (Wes's minutes, 31 Dec 2026).
        $this->fakeAi('{"room": "kitchen", "confidence": 90, "privacy": []}', '{"room": "exterior", "confidence": 95, "privacy": []}');
        $this->upload($this->jpeg(1600, 1200))->assertOk();
        $this->upload($this->jpeg(1600, 1200, seed: 300), 'front.jpg')->assertOk();

        $front = ListingMedia::query()->where('room', 'exterior')->sole();
        $this->assertTrue($front->is_hero);
        $this->assertSame(1, $front->position);
        $this->assertFalse(ListingMedia::query()->where('room', 'kitchen')->sole()->is_hero);

        // Once the seller puts the photos in their own order, the AI leaves their cover alone.
        $kitchen = ListingMedia::query()->where('room', 'kitchen')->sole();
        $this->actingAs($this->seller)->putJson("/seller/listings/{$this->listing->public_id}/media/order", ['type' => 'photo', 'ids' => [$kitchen->id, $front->id]])->assertOk();
        $this->assertTrue($this->listing->refresh()->photos_arranged);
        $this->fakeAi('{"room": "exterior", "confidence": 95, "privacy": []}');
        $this->upload($this->jpeg(1600, 1200, seed: 77), 'front2.jpg')->assertOk();
        $this->assertTrue($kitchen->refresh()->is_hero);
    }

    public function test_new_photos_are_labelled_and_checked_for_privacy_without_using_ai_requests(): void
    {
        $fake = $this->fakeAi('{"room": "kitchen", "confidence": 92, "privacy": ["faces", "house_number", "made_up"]}');

        $this->upload($this->jpeg(1600, 1200))->assertOk();

        $photo = ListingMedia::query()->sole();
        $this->assertSame('kitchen', $photo->room);
        $this->assertSame(92, $photo->room_confidence);
        $this->assertNotNull($photo->coached_at);
        // The street address is shown, so a visible house number is not a problem.
        $this->assertSame(['privacy_faces'], array_column($photo->checks ?? [], 'key'));
        $this->assertSame(config('ai.models.checker'), $fake->calls[0]['model']);
        $this->assertSame('image', $fake->calls[0]['content'][0]['type']);

        $this->assertSame(1, DB::table('listing_ai_generations')->where('kind', PhotoCoach::KIND)->count());
        $this->actingAs($this->seller)->getJson("/seller/listings/{$this->listing->public_id}/media")->assertOk()
            ->assertJsonPath('media.0.room', 'kitchen')
            ->assertJsonPath('media.0.room_guessed', true)
            ->assertJsonPath('listing.ai.used', 0)
            ->assertJsonPath('listing.photoCoach.pending', false);

        // Coaching runs once per photo.
        app(PhotoCoach::class)->coach($photo->refresh());
        $this->assertCount(1, $fake->calls);
    }

    public function test_a_house_number_is_flagged_when_the_address_is_hidden(): void
    {
        $this->listing->forceFill(['display_street_address' => false])->save();
        $this->fakeAi('{"room": "exterior", "confidence": 80, "privacy": ["house_number"]}');

        $this->upload($this->jpeg(1600, 1200))->assertOk()->assertJsonPath('media.0.checks.0.key', 'privacy_house_number');
    }

    public function test_coaching_is_skipped_without_ai_and_people_can_set_the_room(): void
    {
        $this->upload($this->jpeg(1600, 1200))->assertOk()
            ->assertJsonPath('media.0.room', null)
            ->assertJsonPath('listing.photoCoach.pending', false)
            ->assertJsonPath('listing.photoCoach.shots', []);

        $id = ListingMedia::query()->sole()->id;
        $this->actingAs($this->seller)->patchJson("/seller/listings/{$this->listing->public_id}/media/{$id}", ['room' => 'bathroom'])->assertOk()
            ->assertJsonPath('media.0.room', 'bathroom')
            ->assertJsonPath('media.0.room_guessed', false);
        $this->actingAs($this->seller)->patchJson("/seller/listings/{$this->listing->public_id}/media/{$id}", ['room' => 'garage'])->assertStatus(422);

        // A later coaching run keeps the room a person chose.
        $this->fakeAi('{"room": "kitchen", "confidence": 99, "privacy": []}');
        app(PhotoCoach::class)->coach(ListingMedia::query()->sole());
        $this->assertSame('bathroom', ListingMedia::query()->sole()->room);
    }

    public function test_the_shot_list_recommended_order_and_cover(): void
    {
        $bed = $this->photo('bedroom', 1, hero: true);
        $kitchen = $this->photo('kitchen', 2);
        $blurryFront = $this->photo('exterior', 3, [['key' => 'blurry', 'message' => 'Looks blurry.']]);
        $living = $this->photo('living', 4);
        $front = $this->photo('exterior', 5);

        $coach = app(PhotoCoach::class);
        $summary = $coach->summary($this->listing);
        $this->assertSame(['the bathroom'], $summary['missing']);
        $this->assertSame([true, true, true, false, true], array_column($summary['shots'], 'done'));
        // Clean front first, then living, kitchen, bedroom; the blurry photo last.
        $this->assertSame([$front->id, $living->id, $kitchen->id, $bed->id, $blurryFront->id], $summary['recommended']);
        $this->assertSame($front->id, $summary['cover']);
        $this->assertTrue($summary['reorder']);

        $this->actingAs($this->seller)->postJson("/seller/listings/{$this->listing->public_id}/media/recommended-order")->assertOk()
            ->assertJsonPath('media.0.id', $front->id)
            ->assertJsonPath('media.0.is_hero', true)
            ->assertJsonPath('listing.photoCoach.reorder', false);

        $score = app(ListingScore::class)->for($this->listing->refresh());
        $this->assertSame('Add a photo of the bathroom: buyers expect one', collect($score['parts'])->firstWhere('key', 'photos')['tip']);
    }

    public function test_land_and_commercial_listings_expect_different_shots(): void
    {
        $coach = app(PhotoCoach::class);
        $this->assertSame(['land'], $coach->expected(new Listing(['category' => PropertyCategory::Land])));
        $this->assertSame(['exterior', 'interior'], $coach->expected(new Listing(['category' => PropertyCategory::Commercial])));
        $this->assertSame(['exterior', 'living', 'kitchen', 'bathroom'], $coach->expected(new Listing(['category' => PropertyCategory::Residential, 'bedrooms' => 0])));
    }
}
