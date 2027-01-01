<?php

namespace Tests\Feature\PropertyCard;

use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Models\Listing;
use App\Domain\PropertyCard\CardChoices;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardFile;
use App\Domain\PropertyCard\Models\PropertyCardRoom;
use App\Domain\PropertyCard\PropertyCards;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 72.1: the Property Card and its rooms. Only the owner opens a card or a photo. */
class PropertyCardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.property_card.enabled' => true, 'compliance.vault.disk' => 'cards']);
        Storage::fake('cards');
        $this->owner = User::factory()->create(['signed_up_as' => 'seller']);
    }

    private function card(): PropertyCard
    {
        return app(PropertyCards::class)->start($this->owner, [
            'category' => 'residential', 'property_type' => 'house', 'street_number' => '5', 'street_name' => 'Example Street',
            'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'beds' => 3, 'baths' => 2, 'cars' => 1,
        ]);
    }

    /** A JPEG with a location written into its EXIF block. */
    private function photoWithLocation(): UploadedFile
    {
        $img = imagecreatetruecolor(1200, 900);
        imagefill($img, 0, 0, (int) imagecolorallocate($img, 120, 160, 140));
        ob_start();
        imagejpeg($img, null, 90);
        $jpeg = (string) ob_get_clean();
        $exif = "Exif\0\0".'GPSLatitude -38.0941 GPSLongitude 144.4156 Camera SecretPhone';
        $segment = "\xFF\xE1".pack('n', strlen($exif) + 2).$exif;
        $path = tempnam(sys_get_temp_dir(), 'pc').'.jpg';
        file_put_contents($path, substr($jpeg, 0, 2).$segment.substr($jpeg, 2));

        return new UploadedFile($path, 'front.jpg', 'image/jpeg', null, true);
    }

    public function test_a_new_card_has_its_first_rooms_from_the_bedrooms_and_bathrooms(): void
    {
        $card = $this->card();

        $this->assertSame(['Entrance', 'Living', 'Kitchen', 'Primary bedroom', 'Bedroom', 'Bedroom', 'Bathroom', 'Bathroom', 'Laundry'], $card->rooms()->pluck('kind')->all());
        $progress = app(PropertyCards::class)->progress($card);
        $this->assertSame(0, $progress['percent']);
        $this->assertSame('Add a photo of the front', $progress['next']['title'] ?? null);
    }

    public function test_a_seller_starts_a_card_from_their_listing_with_nothing_typed_again(): void
    {
        $listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->owner->id, 'street_number' => '21', 'street_name' => 'Jacaranda Avenue',
            'suburb_name' => 'Bayview', 'state' => 'QLD', 'postcode' => '4564', 'property_type' => 'townhouse', 'bedrooms' => 4, 'bathrooms' => 2]);

        $this->actingAs($this->owner)->get('/seller/property-card')->assertInertia(fn (AssertableInertia $p) => $p
            ->component('areas/seller/property-card/index')->where('listings.0.id', $listing->id));
        $this->actingAs($this->owner)->post('/seller/property-card', ['listing_id' => $listing->id])->assertRedirect();

        $card = PropertyCard::query()->sole();
        $this->assertSame('21 Jacaranda Avenue, Bayview QLD 4564', $card->address());
        $this->assertSame('townhouse', $card->property_type);
        $this->assertSame(10, $card->rooms()->count()); // 4 bedrooms and 2 bathrooms
        // Twice does not make a second card.
        $this->actingAs($this->owner)->post('/seller/property-card', ['listing_id' => $listing->id]);
        $this->assertSame(1, PropertyCard::query()->count());
    }

    public function test_commercial_types_are_the_ones_sre_takes(): void
    {
        $this->assertSame(['Offices', 'Retail', 'Industrial / Warehouse', 'Showrooms / Bulky goods', 'Hotel / Leisure', 'Medical / Consulting'],
            array_values(CardChoices::COMMERCIAL_TYPES));
        $this->assertCount(15, CardChoices::HOME_TYPES);
    }

    public function test_a_card_can_be_started_from_an_address(): void
    {
        $this->actingAs($this->owner)->post('/seller/property-card', ['category' => 'commercial', 'property_type' => 'office', 'street_number' => '1',
            'street_name' => 'George Street', 'suburb' => 'Sydney', 'state' => 'NSW', 'postcode' => '2000'])->assertRedirect();
        $card = PropertyCard::query()->sole();
        $this->assertContains('Boardroom', $card->rooms()->pluck('kind')->all());

        $this->actingAs($this->owner)->post('/seller/property-card', ['category' => 'residential', 'property_type' => 'house', 'street_name' => 'X',
            'suburb' => 'Y', 'state' => 'NSW', 'postcode' => '20'])->assertSessionHasErrors('postcode');
    }

    public function test_only_the_owner_opens_a_card_or_a_photo(): void
    {
        $card = $this->card();
        $this->actingAs($this->owner)->post("/seller/property-card/{$card->id}/front", ['photo' => $this->photoWithLocation()])->assertSessionHasNoErrors();
        $file = PropertyCardFile::query()->sole();
        $url = "/seller/property-card/{$card->id}/files/{$file->id}/large";

        $this->actingAs($this->owner)->get("/seller/property-card/{$card->id}")->assertOk();
        $this->actingAs($this->owner)->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private'); // never kept by the browser (live test, 1 Jan 2027)

        $agency = Agency::factory()->create();
        $strangers = [
            'another seller' => User::factory()->create(['signed_up_as' => 'seller']),
            'an agent' => User::factory()->memberOf($agency)->create(),
            'HQ support' => User::factory()->support()->create(),
            'a super admin' => User::factory()->superAdmin()->create(),
        ];
        foreach ($strangers as $who => $user) {
            $this->assertSame(404, $this->actingAs($user)->get("/seller/property-card/{$card->id}")->status(), $who);
            $this->assertSame(404, $this->actingAs($user)->get($url)->status(), $who);
            $this->assertSame(404, $this->actingAs($user)->delete("/seller/property-card/{$card->id}", ['confirm' => true])->status(), $who);
        }
        $this->assertTrue(PropertyCard::query()->whereKey($card->id)->exists());
        auth()->logout();
        $this->get($url)->assertRedirect(); // signed out: to the sign-in page
    }

    public function test_photos_are_encrypted_and_the_place_is_taken_out(): void
    {
        $card = $this->card();
        $this->actingAs($this->owner)->post("/seller/property-card/{$card->id}/front", ['photo' => $this->photoWithLocation()]);
        $file = PropertyCardFile::query()->sole();

        foreach ($file->paths as $path) {
            $raw = (string) Storage::disk('cards')->get($path);
            $this->assertStringNotContainsString("\xFF\xD8", substr($raw, 0, 2), 'stored encrypted, not as a JPEG');
        }
        $served = $this->actingAs($this->owner)->get("/seller/property-card/{$card->id}/files/{$file->id}/large")->getContent();
        $this->assertStringStartsWith("\xFF\xD8", (string) $served);
        $this->assertStringNotContainsString('GPSLatitude', (string) $served);
        $this->assertStringNotContainsString('SecretPhone', (string) $served);
        $this->assertSame($file->id, $card->fresh()?->front_file_id);
    }

    public function test_taking_the_home_away_deletes_every_file(): void
    {
        $card = $this->card();
        $this->actingAs($this->owner)->post("/seller/property-card/{$card->id}/front", ['photo' => $this->photoWithLocation()]);
        $this->assertNotEmpty(Storage::disk('cards')->allFiles());

        $this->actingAs($this->owner)->delete("/seller/property-card/{$card->id}")->assertSessionHasErrors('confirm');
        $this->actingAs($this->owner)->delete("/seller/property-card/{$card->id}", ['confirm' => true])->assertRedirect('/seller/property-card');

        $this->assertSame([], Storage::disk('cards')->allFiles());
        $this->assertSame(0, PropertyCard::query()->count());
        $this->assertSame(0, PropertyCardRoom::query()->count());
        $this->assertSame(0, PropertyCardFile::query()->count());
    }

    public function test_closing_the_account_deletes_every_file(): void
    {
        $card = $this->card();
        $this->actingAs($this->owner)->post("/seller/property-card/{$card->id}/front", ['photo' => $this->photoWithLocation()]);

        auth()->logout(); // as Settings does before the account goes
        $this->owner->delete();

        $this->assertSame([], Storage::disk('cards')->allFiles());
        $this->assertSame(0, PropertyCard::query()->count());
    }

    public function test_rooms_can_be_added_named_ordered_and_removed(): void
    {
        $card = $this->card();
        $this->actingAs($this->owner)->post("/seller/property-card/{$card->id}/rooms", ['kind' => 'Study'])->assertRedirect();
        $this->actingAs($this->owner)->post("/seller/property-card/{$card->id}/rooms", ['kind' => 'Boardroom'])->assertSessionHasErrors('kind'); // commercial only
        $study = PropertyCardRoom::query()->where('kind', 'Study')->sole();
        $this->actingAs($this->owner)->patch("/seller/property-card/{$card->id}/rooms/{$study->id}", ['name' => 'Home office']);
        $this->assertSame('Home office', $study->fresh()?->label());

        $ids = $card->rooms()->pluck('id')->reverse()->values()->all();
        $this->actingAs($this->owner)->post("/seller/property-card/{$card->id}/rooms/order", ['rooms' => $ids]);
        $this->assertSame('Home office', $card->rooms()->first()?->label());

        $this->actingAs($this->owner)->delete("/seller/property-card/{$card->id}/rooms/{$study->id}");
        $this->assertNull($study->fresh());

        $other = app(PropertyCards::class)->start(User::factory()->create(), ['category' => 'residential', 'property_type' => 'house', 'street_name' => 'A', 'suburb' => 'B', 'state' => 'NSW', 'postcode' => '2000']);
        $theirs = $other->rooms()->first();
        $this->actingAs($this->owner)->delete("/seller/property-card/{$card->id}/rooms/{$theirs?->id}")->assertNotFound();
        $this->actingAs($this->owner)->delete("/seller/property-card/{$other->id}/rooms/{$theirs?->id}")->assertNotFound();
    }

    public function test_the_home_details_save_by_themselves(): void
    {
        $card = $this->card();
        $this->actingAs($this->owner)->patch("/seller/property-card/{$card->id}", ['beds' => 4, 'land_m2' => 640, 'property_type' => 'villa'])->assertSessionHasNoErrors();
        $card->refresh();
        $this->assertSame(4, $card->beds);
        $this->assertSame(640.0, $card->land_m2);
        $this->assertSame('villa', $card->property_type);
        $this->actingAs($this->owner)->patch("/seller/property-card/{$card->id}", ['category' => 'commercial'])->assertSessionHasErrors('category');
    }

    public function test_switched_off_it_is_not_found_and_not_in_the_menu(): void
    {
        $card = $this->card();
        config(['features.property_card.enabled' => false]);

        $this->actingAs($this->owner)->get('/seller/property-card')->assertNotFound();
        $this->actingAs($this->owner)->get("/seller/property-card/{$card->id}")->assertNotFound();
        $this->actingAs($this->owner)->get('/seller')->assertInertia(fn (AssertableInertia $p) => $p->where('features.property_card', false));
    }
}
