<?php

namespace Tests\Feature\PropertyCard;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\PropertyCard\CardHelpers;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardFile;
use App\Domain\PropertyCard\Models\PropertyCardLink;
use App\Domain\PropertyCard\PropertyCards;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 76.3 (minutes of 2 Jan 2027): the photographer sends all the photos at once by link; no account; a new link ends the old. */
class PhotographerLinkTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private PropertyCard $card;

    private PropertyCardLink $link;

    private FakeAiClient $ai;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.property_card.enabled' => true, 'compliance.vault.disk' => 'cards', 'inertia.ssr.enabled' => false]);
        Storage::fake('cards');
        $this->ai = new FakeAiClient;
        $this->app->instance(AiClient::class, $this->ai);
        $this->owner = User::factory()->create(['signed_up_as' => 'seller']);
        $this->card = app(PropertyCards::class)->start($this->owner, ['category' => 'residential', 'property_type' => 'house',
            'street_name' => 'Example Street', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'beds' => 2, 'baths' => 1]);
        $this->link = app(CardHelpers::class)->make($this->card, 'Sam Lee', 'photographer', $this->card->rooms()->pluck('id')->map(fn ($id) => (int) $id)->all(), 7);
    }

    private function bulk(string $token, int $n = 2): TestResponse
    {
        return $this->postJson("/card-help/{$token}/photos/bulk", ['photos' => array_map(fn () => UploadedFile::fake()->image('p.jpg', 1200, 900), range(1, $n))]);
    }

    public function test_the_photographer_sends_all_photos_without_an_account_and_the_owner_sees_who_sent_them(): void
    {
        $kitchen = $this->card->rooms()->where('kind', 'Kitchen')->sole();
        $this->ai->push(json_encode(['photos' => [
            ['photo' => 1, 'room' => (string) $kitchen->id, 'caption' => 'Kitchen', 'note' => null, 'label' => false, 'appliance' => null],
            ['photo' => 2, 'room' => (string) $kitchen->id, 'caption' => 'Kitchen, other side', 'note' => null, 'label' => false, 'appliance' => null],
        ]]));
        $this->bulk($this->link->token)->assertOk()->assertJsonPath('received', 2);
        $this->assertSame(2, PropertyCardFile::query()->where('kind', PropertyCardFile::UNSORTED)->where('added_by_link_id', $this->link->id)->count());

        $this->actingAs($this->owner)->get("/seller/property-card/{$this->card->id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('waiting.0.from', 'Sam Lee (photographer)')->where('waiting.0.room', (string) $kitchen->id));

        $files = PropertyCardFile::query()->where('kind', PropertyCardFile::UNSORTED)->orderBy('id')->get();
        $this->actingAs($this->owner)->post("/seller/property-card/{$this->card->id}/photos/place", ['items' => $files->map(fn ($f) => ['file' => $f->id, 'room' => (string) $kitchen->id])->all()])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, $kitchen->photos()->whereNotNull('added_by_link_id')->count()); // checked by the owner, so theirs now
        $this->assertSame(2, $kitchen->photos()->count());
    }

    public function test_a_new_link_ends_the_old_one_and_an_ended_link_takes_nothing(): void
    {
        $old = $this->link->token;
        $this->actingAs($this->owner)->post("/seller/property-card/{$this->card->id}/links/{$this->link->id}/renew")
            ->assertSessionHas('status', 'A new link is ready for Sam Lee. The old one no longer works.');
        $this->assertNotNull($this->link->refresh()->ended_at);
        $new = PropertyCardLink::query()->whereNull('ended_at')->sole();
        $this->assertSame(['Sam Lee', 'photographer'], [$new->name, $new->role]);
        $this->assertEqualsWithDelta(now()->addDays(7)->timestamp, $new->expires_at->timestamp, 5);

        $this->bulk($old)->assertNotFound(); // the old link takes nothing
        $this->ai->push(json_encode(['photos' => []]));
        $this->bulk($new->token, 1)->assertOk();
        $other = User::factory()->create(['signed_up_as' => 'seller']);
        $this->actingAs($other)->post("/seller/property-card/{$this->card->id}/links/{$new->id}/renew")->assertNotFound();
    }

    public function test_limits_per_request_and_per_link(): void
    {
        $this->bulk($this->link->token, 9)->assertStatus(422)->assertJsonPath('errors.photos.0', 'Send up to 8 photos at a time.');
        $this->postJson("/card-help/{$this->link->token}/photos/bulk", ['photos' => [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]])->assertStatus(422);
    }
}
