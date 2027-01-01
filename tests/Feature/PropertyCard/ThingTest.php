<?php

namespace Tests\Feature\PropertyCard;

use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardFile;
use App\Domain\PropertyCard\Models\PropertyCardRoom;
use App\Domain\PropertyCard\Models\PropertyCardThing;
use App\Domain\PropertyCard\PropertyCards;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 72.3: appliances and the home. Price and serial encrypted; pins only on the owner's photos. */
class ThingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private PropertyCard $card;

    private PropertyCardRoom $kitchen;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.property_card.enabled' => true, 'compliance.vault.disk' => 'cards']);
        Storage::fake('cards');
        $this->owner = User::factory()->create(['signed_up_as' => 'seller']);
        $this->card = $this->newCard($this->owner);
        $this->kitchen = $this->card->rooms()->where('kind', 'Kitchen')->sole();
    }

    private function newCard(User $owner, string $category = 'residential'): PropertyCard
    {
        return app(PropertyCards::class)->start($owner, ['category' => $category, 'property_type' => $category === 'commercial' ? 'office' : 'house',
            'street_name' => 'Example Street', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'beds' => 2, 'baths' => 1]);
    }

    private function base(): string
    {
        return "/seller/property-card/{$this->card->id}";
    }

    private function oven(): PropertyCardThing
    {
        $this->actingAs($this->owner)->post($this->base().'/things', ['room_id' => $this->kitchen->id, 'name' => 'Oven', 'brand' => 'Nordvik', 'model' => 'OV-60',
            'power' => 'Electric', 'price' => 1890, 'bought_on' => '2024-03', 'warranty_until' => '2027-03-01', 'serial' => 'SN-4X7QK2', 'stays' => true])->assertSessionHasNoErrors();

        return PropertyCardThing::query()->latest('id')->firstOrFail();
    }

    public function test_an_appliance_keeps_price_and_serial_encrypted(): void
    {
        $oven = $this->oven();
        $this->assertSame('1890', $oven->price);
        $this->assertSame('SN-4X7QK2', $oven->serial);
        $this->assertSame('2024-03-01', $oven->bought_on?->toDateString());
        $raw = DB::table('property_card_things')->where('id', $oven->id)->first();
        $this->assertStringNotContainsString('1890', (string) $raw?->price);
        $this->assertStringNotContainsString('4X7QK2', (string) $raw?->serial);

        $this->actingAs($this->owner)->get("{$this->base()}/rooms/{$this->kitchen->id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('things.0.name', 'Oven')->where('things.0.price', 1890)->where('things.0.bought_on', '2024-03'));
        $this->actingAs($this->owner)->get($this->base())->assertInertia(fn (AssertableInertia $p) => $p->where('card.things', 1));
    }

    public function test_only_the_name_is_needed_and_dates_are_checked(): void
    {
        $this->actingAs($this->owner)->post($this->base().'/things', ['name' => 'Dryer'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post($this->base().'/things', ['name' => ''])->assertSessionHasErrors('name');
        $this->actingAs($this->owner)->post($this->base().'/things', ['name' => 'TV', 'bought_on' => now()->addYear()->format('Y-m')])->assertSessionHasErrors('bought_on');
        $this->actingAs($this->owner)->post($this->base().'/things', ['name' => 'TV', 'power' => 'Nuclear'])->assertSessionHasErrors('power');
    }

    public function test_a_pin_goes_only_on_a_photo_of_this_card_and_goes_with_the_photo(): void
    {
        $oven = $this->oven();
        $this->actingAs($this->owner)->post("{$this->base()}/rooms/{$this->kitchen->id}/photos", ['photos' => [UploadedFile::fake()->image('k.jpg', 1200, 900)]]);
        $photo = PropertyCardFile::query()->where('kind', 'photo')->sole();
        $this->actingAs($this->owner)->put("{$this->base()}/things/{$oven->id}", ['pin_file_id' => $photo->id, 'pin_x' => 0.42, 'pin_y' => 0.31])->assertSessionHasNoErrors();
        $this->assertSame(0.42, $oven->fresh()?->pin_x);

        $other = $this->newCard($u = User::factory()->create(['signed_up_as' => 'seller']));
        $this->actingAs($u)->post("/seller/property-card/{$other->id}/rooms/{$other->rooms()->first()?->id}/photos", ['photos' => [UploadedFile::fake()->image('x.jpg', 1200, 900)]]);
        $theirs = PropertyCardFile::query()->where('property_card_id', $other->id)->sole();
        $this->actingAs($this->owner)->put("{$this->base()}/things/{$oven->id}", ['pin_file_id' => $theirs->id, 'pin_x' => 0.5, 'pin_y' => 0.5])->assertNotFound();

        $this->actingAs($this->owner)->delete("{$this->base()}/rooms/{$this->kitchen->id}/photos/{$photo->id}");
        $this->assertNull($oven->fresh()?->pin_file_id);
    }

    public function test_a_receipt_is_an_encrypted_file_that_goes_with_the_appliance(): void
    {
        $oven = $this->oven();
        $pdf = UploadedFile::fake()->createWithContent('receipt.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $this->actingAs($this->owner)->post("{$this->base()}/things/{$oven->id}/receipt", ['receipt' => $pdf])->assertSessionHasNoErrors();
        $file = PropertyCardFile::query()->where('kind', 'receipt')->sole();
        $this->assertStringNotContainsString('%PDF', (string) Storage::disk('cards')->get($file->paths['original']));
        $this->actingAs($this->owner)->get("{$this->base()}/files/{$file->id}/original")->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs(User::factory()->support()->create())->get("{$this->base()}/files/{$file->id}/original")->assertNotFound();
        $this->actingAs($this->owner)->delete("{$this->base()}/things/{$oven->id}");
        $this->assertSame([], Storage::disk('cards')->allFiles());
    }

    public function test_removing_a_room_keeps_its_appliances(): void
    {
        $oven = $this->oven();
        $this->actingAs($this->owner)->delete("{$this->base()}/rooms/{$this->kitchen->id}");
        $this->assertNull($oven->fresh()?->property_card_room_id);
        $this->assertNotNull($oven->fresh());
    }

    public function test_nobody_else_reaches_an_appliance(): void
    {
        $oven = $this->oven();
        foreach ([User::factory()->create(['signed_up_as' => 'seller']), User::factory()->superAdmin()->create()] as $user) {
            $this->actingAs($user)->put("{$this->base()}/things/{$oven->id}", ['name' => 'Hacked'])->assertNotFound();
            $this->actingAs($user)->delete("{$this->base()}/things/{$oven->id}")->assertNotFound();
            $this->actingAs($user)->post("{$this->base()}/things", ['name' => 'X'])->assertNotFound();
        }
        $this->assertSame('Oven', $oven->fresh()?->name);
        $mine = $this->newCard($this->owner);
        $this->actingAs($this->owner)->put("/seller/property-card/{$mine->id}/things/{$oven->id}", ['name' => 'Moved'])->assertNotFound();
    }

    public function test_the_home_features_hot_water_power_and_plan(): void
    {
        $this->actingAs($this->owner)->patch($this->base(), ['features' => ['dishwasher', 'deck'], 'hot_water' => 'Solar with gas boost', 'power' => ['Solar panels'], 'plan' => 'sell'])
            ->assertSessionHasNoErrors();
        $card = $this->card->fresh();
        $this->assertSame(['dishwasher', 'deck'], $card?->features);
        $this->assertSame('sell', $card?->plan);
        // Commercial features only for a commercial place.
        $this->actingAs($this->owner)->patch($this->base(), ['features' => ['loading_dock']])->assertSessionHasErrors('features.0');
        $office = $this->newCard($this->owner, 'commercial');
        $this->actingAs($this->owner)->patch("/seller/property-card/{$office->id}", ['features' => ['loading_dock', 'cbd_access']])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->get("/seller/property-card/{$office->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('home.features.commercial.cbd_access', 'CBD access'));
        $this->actingAs($this->owner)->get($this->base())->assertInertia(fn (AssertableInertia $p) => $p->missing('home.features.commercial'));
    }
}
