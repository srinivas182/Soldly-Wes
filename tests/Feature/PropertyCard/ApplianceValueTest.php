<?php

namespace Tests\Feature\PropertyCard;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Ai\NoAiClient;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardThing;
use App\Domain\PropertyCard\PropertyCards;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 76.2 (minutes of 2 Jan 2027): AI estimates an appliance's value today from its photo, condition and year bought. */
class ApplianceValueTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private PropertyCard $card;

    private PropertyCardThing $dishwasher;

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
        $kitchen = $this->card->rooms()->where('kind', 'Kitchen')->sole();
        $this->dishwasher = PropertyCardThing::query()->create(['property_card_id' => $this->card->id, 'property_card_room_id' => $kitchen->id,
            'name' => 'Dishwasher', 'brand' => 'Nordvik', 'model' => 'DW614SS', 'price' => '999', 'bought_on' => now()->subYears(4)->startOfMonth()]);
    }

    private function url(): string
    {
        return "/seller/property-card/{$this->card->id}/things/{$this->dishwasher->id}/value";
    }

    public function test_the_ai_estimates_a_range_with_its_reasons_from_the_photo_condition_and_year(): void
    {
        $this->ai->push(json_encode(['low' => 347, 'high' => 1400, 'reason' => 'A 4-year-old stainless dishwasher in good condition; most last 10 to 12 years.']));
        $this->actingAs($this->owner)->post($this->url(), ['condition' => 'Good', 'photo' => UploadedFile::fake()->image('dw.jpg', 1200, 900)])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Value estimated');

        $call = $this->ai->calls[0];
        $this->assertSame('image', $call['content'][0]['type']);
        $facts = end($call['content'])['text'];
        $this->assertStringContainsString('"condition":"Good"', $facts);
        $this->assertStringContainsString('"price_paid_aud":999', $facts);
        $this->assertStringContainsString('"years_old":4', $facts);

        $thing = $this->dishwasher->refresh();
        $this->assertSame('350', $thing->value_low); // rounded to $10
        $this->assertSame('999', $thing->value_high); // never more than it cost
        $this->assertNotSame('350', DB::table('property_card_things')->where('id', $thing->id)->value('value_low')); // encrypted
        $this->assertNotNull($thing->photo_file_id);

        $kitchen = $this->card->rooms()->where('kind', 'Kitchen')->sole();
        $this->actingAs($this->owner)->get("/seller/property-card/{$this->card->id}/rooms/{$kitchen->id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('things.0.condition', 'Good')
            ->where('things.0.value.low', 350)
            ->where('things.0.value.high', 999)
            ->where('things.0.value.reason', 'A 4-year-old stainless dishwasher in good condition; most last 10 to 12 years.')
            ->whereNot('things.0.photo', null));
    }

    public function test_the_appliance_window_gets_the_estimate_back_without_closing(): void
    {
        $this->ai->push(json_encode(['low' => 120, 'high' => 180, 'reason' => 'Older model, fair condition.']));
        $this->actingAs($this->owner)->postJson($this->url(), ['condition' => 'Fair'])->assertOk()
            ->assertJsonPath('thing.value.low', 120)->assertJsonPath('thing.value.high', 180)->assertJsonPath('thing.condition', 'Fair');
        $this->assertSame('No photo.', strtok(end($this->ai->calls[0]['content'])['text'], "\n"));
    }

    public function test_condition_is_needed_and_the_ai_may_be_off(): void
    {
        $this->actingAs($this->owner)->post($this->url(), [])->assertSessionHasErrors(['condition' => 'Choose its condition first.']);
        $this->actingAs($this->owner)->post($this->url(), ['condition' => 'Shiny'])->assertSessionHasErrors('condition');
        $this->app->instance(AiClient::class, new NoAiClient);
        $this->actingAs($this->owner)->post($this->url(), ['condition' => 'Fair'])->assertSessionHasErrors('value');
        $this->assertNull($this->dishwasher->refresh()->valued_at);
    }

    public function test_only_the_owner(): void
    {
        $other = User::factory()->create(['signed_up_as' => 'seller']);
        $this->actingAs($other)->post($this->url(), ['condition' => 'Good'])->assertNotFound();
    }
}
