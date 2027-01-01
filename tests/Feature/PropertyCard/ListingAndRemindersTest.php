<?php

namespace Tests\Feature\PropertyCard;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Studio\ListingSchema;
use App\Domain\PropertyCard\CardReminders;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardFile;
use App\Domain\PropertyCard\Models\PropertyCardThing;
use App\Domain\PropertyCard\Notifications\PropertyCardCheck;
use App\Domain\PropertyCard\Notifications\WarrantyEnding;
use App\Domain\PropertyCard\PropertyCards;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Sprint 72.7: into my listing (a draft only, nothing private), once a year, warranties, commercial features. */
class ListingAndRemindersTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private PropertyCard $card;

    private Listing $draft;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.property_card.enabled' => true, 'compliance.vault.disk' => 'cards', 'inertia.ssr.enabled' => false]);
        Storage::fake('cards');
        Storage::fake('local');
        $this->owner = User::factory()->create(['signed_up_as' => 'seller']);
        $this->draft = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->owner->id, 'status' => ListingStatus::Draft, 'features' => ['air_conditioning'],
            'description' => 'A sunny family home close to the beach.']);
        $this->card = app(PropertyCards::class)->fromListing($this->owner, $this->draft);
        $this->card->update(['features' => ['dishwasher', 'deck', 'air_conditioning']]);
        $kitchen = $this->card->rooms()->where('kind', 'Kitchen')->sole();
        $kitchen->update(['long_m' => 5.4, 'wide_m' => 4.2, 'notes' => 'Spare key in the shed']);
        $this->actingAs($this->owner)->post("/seller/property-card/{$this->card->id}/rooms/{$kitchen->id}/photos", ['photos' => [$this->photo(20), $this->photo(34)]]);
        PropertyCardThing::query()->create(['property_card_id' => $this->card->id, 'property_card_room_id' => $kitchen->id, 'name' => 'Oven', 'brand' => 'Nordvik', 'model' => 'OV-60',
            'price' => '1890', 'serial' => 'SN-4X7QK2', 'stays' => true]);
        PropertyCardThing::query()->create(['property_card_id' => $this->card->id, 'name' => 'TV', 'price' => '999', 'stays' => false]);
    }

    private function photo(int $step): UploadedFile
    {
        $img = imagecreatetruecolor(1600, 1200);
        imagefill($img, 0, 0, (int) imagecolorallocate($img, 200, 200, 200));
        for ($x = 0; $x < 1600; $x += $step) {
            imagefilledrectangle($img, $x, 0, $x + intdiv($step, 2), 1200, (int) imagecolorallocate($img, 20, 60, 40));
        }
        ob_start();
        imagejpeg($img, null, 90);

        return UploadedFile::fake()->createWithContent("p{$step}.jpg", (string) ob_get_clean());
    }

    private function send(array $body = [])
    {
        $photos = PropertyCardFile::query()->where('kind', 'photo')->pluck('id')->all();

        return $this->actingAs($this->owner)->post("/seller/property-card/{$this->card->id}/to-listing", [
            'listing' => $this->draft->public_id, 'photos' => $photos, 'features' => true, 'sizes' => true, 'stays' => true, ...$body,
        ]);
    }

    public function test_photos_features_sizes_and_what_stays_go_into_the_draft_and_nothing_private(): void
    {
        $this->send()->assertSessionHas('status', fn ($s) => str_contains((string) $s, 'Added to your draft: 2 photos, 2 new features, room sizes, what stays.'));
        $listing = $this->draft->fresh();
        $this->assertSame(2, $listing?->media()->where('type', MediaType::Photo->value)->count());
        $this->assertEqualsCanonicalizing(['air_conditioning', 'dishwasher', 'deck'], $listing?->features);
        $text = (string) $listing?->description;
        $this->assertStringStartsWith('A sunny family home close to the beach.', $text);
        $this->assertStringContainsString('Room sizes: Kitchen: 5.4 × 4.2 m, 22.7 m².', $text);
        $this->assertStringContainsString('Included with the home: Oven (Nordvik OV-60).', $text);
        foreach (['1890', '1,890', '999', 'SN-4X7QK2', 'Spare key', 'TV'] as $private) {
            $this->assertStringNotContainsString($private, json_encode($listing?->toArray()) ?: '', "nothing private: {$private}");
        }

        // Again: the paragraphs are replaced, not added twice; the same photos are not added twice.
        $this->send();
        $again = (string) $this->draft->fresh()?->description;
        $this->assertSame(1, substr_count($again, 'Room sizes:'));
        $this->assertSame(1, substr_count($again, 'Included with the home:'));
        $this->assertSame(2, $this->draft->fresh()?->media()->where('type', MediaType::Photo->value)->count());
    }

    public function test_only_a_draft_of_the_owner_takes_it(): void
    {
        $this->draft->forceFill(['status' => ListingStatus::Active])->save();
        $this->send()->assertNotFound();
        $theirs = Listing::factory()->create(['agency_id' => null, 'seller_id' => User::factory()->create()->id, 'status' => ListingStatus::Draft]);
        $this->send(['listing' => $theirs->public_id])->assertNotFound();
        $this->actingAs(User::factory()->superAdmin()->create())->post("/seller/property-card/{$this->card->id}/to-listing", ['listing' => $this->draft->public_id])->assertNotFound();
    }

    public function test_once_a_year_and_before_a_warranty_ends_each_once(): void
    {
        Notification::fake();
        PropertyCardThing::query()->where('name', 'Oven')->update(['warranty_until' => now()->addDays(20)->toDateString()]);
        PropertyCard::query()->whereKey($this->card->id)->update(['updated_at' => now()->subMonths(13)]);

        $this->assertSame(['checks' => 1, 'warranties' => 1], app(CardReminders::class)->send());
        Notification::assertSentTo($this->owner, PropertyCardCheck::class, fn (PropertyCardCheck $n) => count($n->ending) === 1 && $n->ending[0]->name === 'Oven');
        Notification::assertSentTo($this->owner, WarrantyEnding::class);
        $this->assertSame(['checks' => 0, 'warranties' => 0], app(CardReminders::class)->send());

        config(['features.property_card.enabled' => false]);
        PropertyCard::query()->whereKey($this->card->id)->update(['check_told_at' => now()->subYears(2), 'updated_at' => now()->subYears(2)]);
        $this->assertSame(['checks' => 0, 'warranties' => 0], app(CardReminders::class)->send());
    }

    public function test_a_change_to_a_room_counts_as_a_change_to_the_card(): void
    {
        PropertyCard::query()->whereKey($this->card->id)->update(['updated_at' => now()->subMonths(13)]);
        $this->card->rooms()->first()?->update(['floor' => 'Carpet']);
        $this->assertTrue($this->card->fresh()?->updated_at?->isToday());
    }

    public function test_commercial_features_show_only_for_a_commercial_listing(): void
    {
        $groups = function (PropertyCategory $c): array {
            $listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->owner->id, 'category' => $c]);
            $field = collect(collect(app(ListingSchema::class)->sections($listing))->firstWhere('key', 'features')['fields'])->firstWhere('key', 'features');

            return (array) ($field['groups'] ?? []);
        };
        $this->assertArrayNotHasKey('commercial', $groups(PropertyCategory::Residential));
        $commercial = $groups(PropertyCategory::Commercial)['commercial'];
        $this->assertSame(['Boardroom', 'CBD access', 'Fit-out funding', 'Freeway access', 'Lease incentives', 'Loading docks', 'Outdoor space', 'Shower facilities', 'Signage options'], array_values($commercial));
    }
}
