<?php

namespace Tests\Feature\PropertyCard;

use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardFile;
use App\Domain\PropertyCard\Models\PropertyCardRoom;
use App\Domain\PropertyCard\PropertyCards;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 72.2: a room. Photos, size drawn to scale, surfaces from pictures, more, copy a room. */
class RoomTest extends TestCase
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
        $this->card = app(PropertyCards::class)->start($this->owner, ['category' => 'residential', 'property_type' => 'house', 'street_number' => '5',
            'street_name' => 'Example Street', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'beds' => 2, 'baths' => 1]);
        $this->kitchen = $this->card->rooms()->where('kind', 'Kitchen')->sole();
    }

    private function url(string $end = ''): string
    {
        return "/seller/property-card/{$this->card->id}/rooms/{$this->kitchen->id}{$end}";
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->image('kitchen.jpg', 1200, 900);
    }

    public function test_a_room_saves_its_size_and_surfaces_and_is_done_with_a_photo(): void
    {
        $this->actingAs($this->owner)->get($this->url())->assertInertia(fn (AssertableInertia $p) => $p
            ->component('areas/seller/property-card/room')->where('room.has_bench', true)->where('place.at', 3)->where('room.missing', ['photo', 'size', 'floor']));

        $this->actingAs($this->owner)->put($this->url(), ['long_m' => 5.4, 'wide_m' => 4.2, 'ceiling_m' => 2.7, 'floor' => 'Timber', 'walls' => 'Painted plaster',
            'bench' => 'Engineered stone'])->assertSessionHasNoErrors();
        $this->kitchen->refresh();
        $this->assertSame(22.7, $this->kitchen->area());
        $this->actingAs($this->owner)->post($this->url('/photos'), ['photos' => [$this->photo(), $this->photo()]])->assertSessionHasNoErrors();

        $this->actingAs($this->owner)->get($this->url())->assertInertia(fn (AssertableInertia $p) => $p->where('room.missing', [])->has('photos', 2));
        $this->assertSame(3, app(PropertyCards::class)->progress($this->card)['done']);
    }

    public function test_own_words_the_area_alone_and_silly_sizes(): void
    {
        $this->actingAs($this->owner)->put($this->url(), ['area_m2' => 18, 'floor' => 'Recycled brick pavers'])->assertSessionHasNoErrors();
        $this->assertSame(18.0, $this->kitchen->fresh()?->area());
        $this->assertSame('Recycled brick pavers', $this->kitchen->fresh()?->floor);
        $this->actingAs($this->owner)->put($this->url(), ['long_m' => 500, 'ceiling_m' => 0.5])->assertSessionHasErrors(['long_m', 'ceiling_m']);
    }

    public function test_more_about_the_room_with_own_lines_and_encrypted_notes(): void
    {
        $extras = array_map(fn ($i) => ['name' => "Line {$i}", 'value' => 'x'], range(1, 21));
        $this->actingAs($this->owner)->put($this->url(), ['extras' => $extras])->assertSessionHasErrors('extras');

        $this->actingAs($this->owner)->put($this->url(), [
            'heating' => ['Reverse cycle', 'Ceiling fan'], 'window_type' => 'Aluminium', 'window_cover' => 'Roller blinds', 'window_size' => '2.4 × 1.5 m',
            'window_locks' => true, 'ceiling' => 'Exposed beams', 'storage' => 'Walk-in pantry',
            'extras' => [['name' => ' Skirting ', 'value' => 'Oak, 120 mm']], 'notes' => 'Spare key in the garage',
        ])->assertSessionHasNoErrors();
        $room = $this->kitchen->fresh();
        $this->assertSame([['name' => 'Skirting', 'value' => 'Oak, 120 mm']], $room?->extras);
        $this->assertSame(['Reverse cycle', 'Ceiling fan'], $room?->heating);
        $this->assertTrue($room?->window_locks);
        $raw = (string) DB::table('property_card_rooms')->where('id', $this->kitchen->id)->value('notes');
        $this->assertStringNotContainsString('Spare key', $raw, 'notes are encrypted in the database');
        $this->assertSame('Spare key in the garage', $room?->notes);
    }

    public function test_copy_a_room_takes_size_and_surfaces_but_not_photos_or_notes(): void
    {
        $this->actingAs($this->owner)->put($this->url(), ['long_m' => 4, 'wide_m' => 3, 'floor' => 'Carpet', 'notes' => 'Private', 'extras' => [['name' => 'Fan', 'value' => 'Yes']]]);
        $this->actingAs($this->owner)->post($this->url('/photos'), ['photos' => [$this->photo()]]);

        $this->actingAs($this->owner)->post($this->url('/copy'))->assertRedirect();
        $copy = PropertyCardRoom::query()->where('kind', 'Kitchen')->whereKeyNot($this->kitchen->id)->sole();
        $this->assertSame(12.0, $copy->area());
        $this->assertSame('Carpet', $copy->floor);
        $this->assertSame([['name' => 'Fan', 'value' => 'Yes']], $copy->extras);
        $this->assertNull($copy->notes);
        $this->assertSame(0, $copy->photos()->count());
    }

    public function test_photos_are_encrypted_removable_and_limited(): void
    {
        $this->actingAs($this->owner)->post($this->url('/photos'), ['photos' => [$this->photo()]]);
        $file = PropertyCardFile::query()->where('kind', 'photo')->sole();
        foreach ($file->paths as $path) {
            $this->assertStringStartsNotWith("\xFF\xD8", (string) Storage::disk('cards')->get($path));
        }
        $this->actingAs($this->owner)->delete($this->url("/photos/{$file->id}"))->assertRedirect();
        $this->assertSame([], Storage::disk('cards')->allFiles());

        $many = array_map(fn () => $this->photo(), range(1, 21));
        $this->actingAs($this->owner)->post($this->url('/photos'), ['photos' => $many])->assertSessionHasErrors('photos');
    }

    public function test_nobody_else_reaches_a_room(): void
    {
        foreach ([User::factory()->create(['signed_up_as' => 'seller']), User::factory()->support()->create(), User::factory()->superAdmin()->create()] as $user) {
            $this->actingAs($user)->get($this->url())->assertNotFound();
            $this->actingAs($user)->put($this->url(), ['floor' => 'Carpet'])->assertNotFound();
            $this->actingAs($user)->post($this->url('/photos'), ['photos' => [$this->photo()]])->assertNotFound();
            $this->actingAs($user)->post($this->url('/copy'))->assertNotFound();
        }
        $this->assertNull($this->kitchen->fresh()?->floor);
        $other = app(PropertyCards::class)->start(User::factory()->create(), ['category' => 'residential', 'property_type' => 'house', 'street_name' => 'A', 'suburb' => 'B', 'state' => 'NSW', 'postcode' => '2000']);
        $this->actingAs($this->owner)->get("/seller/property-card/{$this->card->id}/rooms/{$other->rooms()->first()?->id}")->assertNotFound();
    }
}
