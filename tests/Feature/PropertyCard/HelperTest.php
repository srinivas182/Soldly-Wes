<?php

namespace Tests\Feature\PropertyCard;

use App\Domain\PropertyCard\CardHelpers;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardFile;
use App\Domain\PropertyCard\Models\PropertyCardLink;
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

/** Sprint 72.5: get help by link. Chosen rooms only, nothing private, everything marked until the owner decides. */
class HelperTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private PropertyCard $card;

    private PropertyCardRoom $kitchen;

    private PropertyCardRoom $bedroom;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.property_card.enabled' => true, 'compliance.vault.disk' => 'cards']);
        Storage::fake('cards');
        $this->owner = User::factory()->create(['signed_up_as' => 'seller']);
        $this->card = app(PropertyCards::class)->start($this->owner, ['category' => 'residential', 'property_type' => 'house', 'street_number' => '9',
            'street_name' => 'Check Street', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'beds' => 2, 'baths' => 1]);
        $this->kitchen = $this->card->rooms()->where('kind', 'Kitchen')->sole();
        $this->bedroom = $this->card->rooms()->where('kind', 'Primary bedroom')->sole();
        // The owner's own private things in the kitchen.
        $this->kitchen->update(['floor' => 'Timber', 'notes' => 'Key under the mat']);
        $this->actingAs($this->owner)->post("/seller/property-card/{$this->card->id}/rooms/{$this->kitchen->id}/photos", ['photos' => [UploadedFile::fake()->image('own.jpg', 1200, 900)]]);
        PropertyCardThing::query()->create(['property_card_id' => $this->card->id, 'property_card_room_id' => $this->kitchen->id, 'name' => 'Oven', 'price' => '1890', 'serial' => 'SN-SECRET-77']);
    }

    private function link(int $days = 7): string
    {
        $this->actingAs($this->owner)->post("/seller/property-card/{$this->card->id}/links", ['name' => 'Tom', 'role' => 'photographer', 'rooms' => [$this->kitchen->id], 'days' => $days])
            ->assertSessionHasNoErrors();
        $link = PropertyCardLink::query()->latest('id')->firstOrFail();
        $this->assertSame(40, strlen($link->token));
        auth()->logout();

        return $link->token;
    }

    public function test_a_link_is_forty_random_signs_kept_hashed_and_encrypted(): void
    {
        $token = $this->link();
        $raw = DB::table('property_card_links')->first();
        $this->assertSame(hash('sha256', $token), $raw?->token_hash);
        $this->assertStringNotContainsString($token, (string) $raw?->token);
        $this->actingAs($this->owner)->get("/seller/property-card/{$this->card->id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('links.0.name', 'Tom')->where('links.0.live', true)->where('links.0.url', route('card-help.show', ['token' => $token])));
    }

    public function test_the_helper_sees_the_chosen_room_and_nothing_private(): void
    {
        $token = $this->link();
        $response = $this->get("/card-help/{$token}")->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $response->assertInertia(fn (AssertableInertia $p) => $p->component('property-card/help')
            ->where('address', '9 Check Street, Lara VIC 3212')->has('rooms', 1)->where('rooms.0.label', 'Kitchen')->where('rooms.0.floor', 'Timber')->where('rooms.0.photos', []));
        $page = (string) $response->getContent();
        $ownPhoto = PropertyCardFile::query()->sole();
        foreach (['Key under the mat', '1890', 'SN-SECRET-77', 'Primary bedroom', $ownPhoto->id] as $private) { // "Oven" is a public suggestion
            $this->assertStringNotContainsString($private, $page, "helper must not see {$private}");
        }
        $this->get("/card-help/{$token}/files/{$ownPhoto->id}")->assertNotFound();
        $this->assertNotNull(PropertyCardLink::query()->first()?->opened_at);
    }

    public function test_the_helper_cannot_reach_a_room_that_was_not_chosen(): void
    {
        $token = $this->link();
        $this->put("/card-help/{$token}/rooms/{$this->bedroom->id}", ['floor' => 'Carpet'])->assertNotFound();
        $this->post("/card-help/{$token}/rooms/{$this->bedroom->id}/photos", ['photos' => [UploadedFile::fake()->image('x.jpg', 1200, 900)]])->assertNotFound();
        $this->post("/card-help/{$token}/rooms/{$this->bedroom->id}/things", ['name' => 'TV'])->assertNotFound();
        $this->assertNull($this->bedroom->fresh()?->floor);
    }

    public function test_the_helper_fills_only_what_is_empty_and_the_owner_keeps_or_removes_it(): void
    {
        $token = $this->link();
        $this->put("/card-help/{$token}/rooms/{$this->kitchen->id}", ['floor' => 'Carpet', 'walls' => 'Exposed brick', 'long_m' => 5.4, 'wide_m' => 4.2])->assertRedirect();
        $room = $this->kitchen->fresh();
        $this->assertSame('Timber', $room?->floor, 'the owner\'s own word stays');
        $this->assertSame('Exposed brick', $room?->walls);
        $tom = PropertyCardLink::query()->sole()->id;
        $this->assertEqualsCanonicalizing(['walls' => $tom, 'long_m' => $tom, 'wide_m' => $tom], $room?->helper_fields);

        $this->actingAs($this->owner)->get("/seller/property-card/{$this->card->id}/rooms/{$this->kitchen->id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('room.helper_fields.walls', 'Tom'));
        $this->actingAs($this->owner)->post("/seller/property-card/{$this->card->id}/helper/keep", ['type' => 'field', 'id' => (string) $this->kitchen->id, 'field' => 'walls']);
        $this->actingAs($this->owner)->post("/seller/property-card/{$this->card->id}/helper/remove", ['type' => 'field', 'id' => (string) $this->kitchen->id, 'field' => 'long_m']);
        $room = $this->kitchen->fresh();
        $this->assertSame('Exposed brick', $room?->walls);
        $this->assertNull($room?->long_m);
        $this->assertSame(['wide_m' => $tom], $room?->helper_fields);
    }

    public function test_helper_photos_and_appliances_are_marked_until_the_owner_decides(): void
    {
        $token = $this->link();
        $this->post("/card-help/{$token}/rooms/{$this->kitchen->id}/photos", ['photos' => [UploadedFile::fake()->image('tom.jpg', 1200, 900)]])->assertRedirect();
        $this->post("/card-help/{$token}/rooms/{$this->kitchen->id}/things", ['name' => 'Rangehood', 'brand' => 'Nordvik'])->assertRedirect();
        $photo = PropertyCardFile::query()->whereNotNull('added_by_link_id')->sole();
        $this->get("/card-help/{$token}/files/{$photo->id}")->assertOk()->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->get("/card-help/{$token}")->assertInertia(fn (AssertableInertia $p) => $p->has('rooms.0.photos', 1)->where('rooms.0.things.0.name', 'Rangehood'));

        $this->actingAs($this->owner)->get("/seller/property-card/{$this->card->id}/rooms/{$this->kitchen->id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('photos.1.added_by', 'Tom')->where('things.1.added_by', 'Tom'));
        $thing = PropertyCardThing::query()->where('name', 'Rangehood')->sole();
        $this->actingAs($this->owner)->post("/seller/property-card/{$this->card->id}/helper/keep", ['type' => 'file', 'id' => $photo->id]);
        $this->actingAs($this->owner)->post("/seller/property-card/{$this->card->id}/helper/remove", ['type' => 'thing', 'id' => (string) $thing->id]);
        $this->assertNull($photo->fresh()?->added_by_link_id);
        $this->assertNull($thing->fresh());
        // The owner's own oven can't be "removed" through this door.
        $oven = PropertyCardThing::query()->where('name', 'Oven')->sole();
        $this->actingAs($this->owner)->post("/seller/property-card/{$this->card->id}/helper/remove", ['type' => 'thing', 'id' => (string) $oven->id])->assertNotFound();
    }

    public function test_nothing_works_after_the_link_ends_or_runs_out(): void
    {
        $token = $this->link();
        $link = PropertyCardLink::query()->sole();
        $this->actingAs($this->owner)->delete("/seller/property-card/{$this->card->id}/links/{$link->id}")->assertRedirect();
        auth()->logout();
        $this->get("/card-help/{$token}")->assertStatus(410)->assertInertia(fn (AssertableInertia $p) => $p->component('property-card/help-ended')->where('ended', true));
        $this->put("/card-help/{$token}/rooms/{$this->kitchen->id}", ['walls' => 'Plaster'])->assertNotFound();

        $token2 = $this->link(1);
        $this->travel(25)->hours();
        $this->get("/card-help/{$token2}")->assertStatus(410);
        $this->post("/card-help/{$token2}/rooms/{$this->kitchen->id}/things", ['name' => 'TV'])->assertNotFound();
        $this->get('/card-help/'.str_repeat('a', 40))->assertNotFound();
    }

    public function test_only_the_owner_makes_or_ends_links_and_links_go_with_the_home(): void
    {
        $other = User::factory()->create(['signed_up_as' => 'seller']);
        $this->actingAs($other)->post("/seller/property-card/{$this->card->id}/links", ['name' => 'X', 'role' => 'trade', 'rooms' => [$this->kitchen->id], 'days' => 7])->assertNotFound();
        $this->actingAs($this->owner)->post("/seller/property-card/{$this->card->id}/links", ['name' => 'X', 'role' => 'trade', 'rooms' => [999999], 'days' => 7])->assertSessionHasErrors('rooms');
        $this->actingAs($this->owner)->post("/seller/property-card/{$this->card->id}/links", ['name' => 'X', 'role' => 'trade', 'rooms' => [$this->kitchen->id], 'days' => 90])->assertSessionHasErrors('days');
        $token = $this->link();
        $this->actingAs($this->owner)->delete("/seller/property-card/{$this->card->id}", ['confirm' => true]);
        $this->assertSame(0, PropertyCardLink::query()->count());
        $this->assertNull(CardHelpers::find($token));
    }
}
