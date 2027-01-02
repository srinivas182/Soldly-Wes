<?php

namespace Tests\Feature\PropertyCard;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Ai\NoAiClient;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardFile;
use App\Domain\PropertyCard\PropertyCards;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 76.1 (minutes of 2 Jan 2027): add all your photos at once; AI sorts them, captions them and adds notes. */
class PhotoSortingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private PropertyCard $card;

    private FakeAiClient $ai;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.property_card.enabled' => true, 'compliance.vault.disk' => 'cards', 'inertia.ssr.enabled' => false]);
        Storage::fake('cards');
        $this->ai = new FakeAiClient;
        $this->app->instance(AiClient::class, $this->ai);
        $this->owner = User::factory()->create(['signed_up_as' => 'seller']);
        $this->card = app(PropertyCards::class)->start($this->owner, ['category' => 'residential', 'property_type' => 'house', 'street_number' => '5',
            'street_name' => 'Example Street', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'beds' => 2, 'baths' => 1]);
    }

    private function url(string $end): string
    {
        return "/seller/property-card/{$this->card->id}{$end}";
    }

    private function photo(string $name = 'p.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 1200, 900);
    }

    public function test_photos_are_sorted_by_ai_and_wait_until_the_owner_puts_them_in_their_rooms(): void
    {
        $kitchen = $this->card->rooms()->where('kind', 'Kitchen')->sole();
        $this->ai->push(json_encode(['photos' => [
            ['photo' => 1, 'room' => (string) $kitchen->id, 'caption' => 'Kitchen, island bench and cooktop', 'note' => 'Stone benchtop, gas cooktop, pendant lights.', 'label' => false, 'appliance' => null],
            ['photo' => 2, 'room' => 'new:Alfresco', 'caption' => 'Covered alfresco', 'note' => 'Timber decking under a pergola.', 'label' => false, 'appliance' => null],
            ['photo' => 3, 'room' => 'new:Spaceship', 'caption' => 'Dishwasher label', 'note' => null, 'label' => true, 'appliance' => 'Dishwasher'],
        ]]));

        $this->actingAs($this->owner)->post($this->url('/photos/bulk'), ['photos' => [$this->photo(), $this->photo(), $this->photo()]], ['Accept' => 'application/json'])
            ->assertOk()->assertJson(['added' => 3, 'ai' => true]);
        $this->assertStringContainsString("The card's rooms", end($this->ai->calls[0]['content'])['text']);
        $this->assertSame('image', $this->ai->calls[0]['content'][1]['type']);
        $this->assertStringContainsString('never the
furniture, decor or belongings', $this->ai->calls[0]['system']); // the home, not the sofa (2 Jan 2027)

        $files = PropertyCardFile::query()->where('kind', PropertyCardFile::UNSORTED)->orderBy('created_at')->orderBy('id')->get();
        $this->assertCount(3, $files);
        $this->assertNull($files[0]->property_card_room_id); // nothing moves by itself
        $this->assertNotSame('Kitchen, island bench and cooktop', DB::table('property_card_files')->where('id', $files[0]->id)->value('caption')); // encrypted

        $this->actingAs($this->owner)->get($this->url(''))->assertInertia(fn (AssertableInertia $p) => $p
            ->has('waiting', 3)
            ->where('waiting.0.room', (string) $kitchen->id)
            ->where('waiting.0.caption', 'Kitchen, island bench and cooktop')
            ->where('waiting.1.room', 'new:Alfresco')
            ->where('waiting.2.room', null) // not a room kind the card offers
            ->where('waiting.2.label', true)
            ->where('waiting.2.appliance', 'Dishwasher')
            ->where('sorter', true));

        $this->actingAs($this->owner)->post($this->url('/photos/place'), ['items' => [
            ['file' => $files[0]->id, 'room' => (string) $kitchen->id, 'caption' => 'Kitchen island', 'note' => 'Stone benchtop.'],
            ['file' => $files[1]->id, 'room' => 'new:Alfresco'],
            ['file' => $files[2]->id, 'room' => 'remove'],
        ]])->assertSessionHas('status', '2 photos put in their rooms; new room: Alfresco; 1 removed.');

        $this->assertSame(1, $kitchen->photos()->count());
        $this->assertSame('Kitchen island', $kitchen->photos()->sole()->caption);
        $alfresco = $this->card->rooms()->where('kind', 'Alfresco')->sole();
        $this->assertSame('Covered alfresco', $alfresco->photos()->sole()->caption); // the AI's caption kept
        $this->assertSame(0, PropertyCardFile::query()->where('kind', PropertyCardFile::UNSORTED)->count());
        $this->actingAs($this->owner)->get("/seller/property-card/{$this->card->id}/rooms/{$kitchen->id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('photos.0.caption', 'Kitchen island')->where('photos.0.note', 'Stone benchtop.'));
    }

    public function test_without_ai_photos_still_wait_for_the_owner_to_choose_each_room(): void
    {
        $this->app->instance(AiClient::class, new NoAiClient);
        $this->actingAs($this->owner)->post($this->url('/photos/bulk'), ['photos' => [$this->photo()]], ['Accept' => 'application/json'])
            ->assertOk()->assertJson(['added' => 1, 'ai' => false]);
        $this->actingAs($this->owner)->get($this->url(''))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('waiting.0.room', null)->where('waiting.0.sorted', false)->where('sorter', false));
    }

    public function test_limits_and_only_the_owner(): void
    {
        $this->actingAs($this->owner)->post($this->url('/photos/bulk'), ['photos' => array_fill(0, 9, $this->photo())], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('errors.photos.0', 'Send up to 8 photos at a time.');
        $other = User::factory()->create(['signed_up_as' => 'seller']);
        $this->actingAs($other)->post($this->url('/photos/bulk'), ['photos' => [$this->photo()]], ['Accept' => 'application/json'])->assertNotFound();
        $this->actingAs($other)->post($this->url('/photos/place'), ['items' => [['file' => str_repeat('a', 26), 'room' => 'remove']]])->assertNotFound();
    }
}
