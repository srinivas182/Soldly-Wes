<?php

namespace Tests\Feature\PropertyCard;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Ai\NoAiClient;
use App\Domain\PropertyCard\LabelReader;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardFile;
use App\Domain\PropertyCard\PropertyCards;
use App\Http\Controllers\PropertyCard\LabelController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Sprint 72.4: read the label. AI never sees the serial number; nothing is kept. */
class LabelTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private PropertyCard $card;

    private FakeAiClient $ai;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.property_card.enabled' => true, 'compliance.vault.disk' => 'cards']);
        Storage::fake('cards');
        $this->ai = new FakeAiClient;
        $this->app->instance(AiClient::class, $this->ai);
        $this->owner = User::factory()->create(['signed_up_as' => 'seller']);
        $this->card = app(PropertyCards::class)->start($this->owner, ['category' => 'residential', 'property_type' => 'house', 'street_name' => 'A', 'suburb' => 'B', 'state' => 'NSW', 'postcode' => '2000']);
    }

    /** A label photo, with or without the black bar burned in. */
    private function label(bool $bar): UploadedFile
    {
        $img = imagecreatetruecolor(800, 500);
        imagefill($img, 0, 0, (int) imagecolorallocate($img, 205, 208, 205));
        imagestring($img, 5, 40, 60, 'NORDVIK DISHWASHER DW614SS-AU  S/N 4X7QK2', (int) imagecolorallocate($img, 40, 40, 40));
        if ($bar) {
            imagefilledrectangle($img, 60, 360, 700, 410, (int) imagecolorallocate($img, 0, 0, 0));
        }
        ob_start();
        imagejpeg($img, null, 90);

        return UploadedFile::fake()->createWithContent('label.jpg', (string) ob_get_clean());
    }

    private function read(bool $bar = true)
    {
        return $this->actingAs($this->owner)->postJson("/seller/property-card/{$this->card->id}/label", ['label' => $this->label($bar)]);
    }

    public function test_the_covered_label_is_read_and_the_picture_sent_has_the_bar(): void
    {
        $this->ai->push('{"name": "Dishwasher", "brand": "Nordvik", "model": "DW614SS-AU", "power": "Electric"}');

        $this->read()->assertOk()->assertExactJson(['name' => 'Dishwasher', 'brand' => 'Nordvik', 'model' => 'DW614SS-AU', 'power' => 'Electric', 'dropped' => false]);

        $this->assertCount(1, $this->ai->calls);
        $sent = base64_decode($this->ai->calls[0]['content'][0]['data'], true);
        $image = imagecreatefromstring((string) $sent);
        $this->assertInstanceOf(\GdImage::class, $image);
        $this->assertTrue(LabelReader::hasBar($image), 'the picture that goes to AI has the black bar in it');
        $this->assertSame([], Storage::disk('cards')->allFiles(), 'nothing is kept');
        $this->assertSame(0, PropertyCardFile::query()->count());
    }

    public function test_without_the_bar_nothing_goes_to_ai(): void
    {
        $this->read(false)->assertStatus(422)->assertJsonPath('message', 'We can\'t see the black bar. Put it over the serial number first.');
        $this->assertCount(0, $this->ai->calls);
    }

    public function test_an_answer_that_looks_like_a_serial_number_is_thrown_away(): void
    {
        $this->ai->push('{"name": "Fridge", "brand": "Coolio", "model": "1234 5678 9012", "power": "Steam"}');

        $this->read()->assertOk()->assertJson(['name' => 'Fridge', 'brand' => 'Coolio', 'model' => null, 'power' => null, 'dropped' => true]);
    }

    public function test_it_says_so_kindly_when_ai_is_not_there_and_limits_a_day(): void
    {
        $this->app->instance(AiClient::class, new NoAiClient);
        $this->read()->assertStatus(503)->assertJsonPath('message', 'Reading labels isn\'t available right now. Type it in instead.');

        for ($i = 0; $i < LabelController::PER_DAY; $i++) {
            RateLimiter::hit('card-label:'.$this->owner->id, 86400);
        }
        $this->read()->assertStatus(429);
    }

    public function test_only_the_owner_can_use_it(): void
    {
        foreach ([User::factory()->create(['signed_up_as' => 'seller']), User::factory()->superAdmin()->create()] as $user) {
            $this->actingAs($user)->postJson("/seller/property-card/{$this->card->id}/label", ['label' => $this->label(true)])->assertNotFound();
        }
        config(['features.property_card.enabled' => false]);
        $this->read()->assertNotFound();
        $this->assertCount(0, $this->ai->calls);
    }
}
