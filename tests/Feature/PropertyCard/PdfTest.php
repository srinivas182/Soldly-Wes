<?php

namespace Tests\Feature\PropertyCard;

use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardThing;
use App\Domain\PropertyCard\PropertyCards;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Sprint 72.6: a PDF for the insurer, with or without prices and serial numbers. */
class PdfTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private PropertyCard $card;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.property_card.enabled' => true, 'compliance.vault.disk' => 'cards']);
        Storage::fake('cards');
        $this->owner = User::factory()->create(['signed_up_as' => 'seller']);
        $this->card = app(PropertyCards::class)->start($this->owner, ['category' => 'residential', 'property_type' => 'house', 'street_number' => '7',
            'street_name' => 'Elm Court', 'suburb' => 'Seaview', 'state' => 'QLD', 'postcode' => '4561', 'beds' => 2, 'baths' => 1]);
        $kitchen = $this->card->rooms()->where('kind', 'Kitchen')->sole();
        $kitchen->update(['long_m' => 5.4, 'wide_m' => 4.2, 'floor' => 'Timber', 'notes' => 'Spare key in the shed', 'extras' => [['name' => 'Skirting', 'value' => 'Oak, 120 mm']]]);
        $this->actingAs($this->owner)->post("/seller/property-card/{$this->card->id}/rooms/{$kitchen->id}/photos", ['photos' => [UploadedFile::fake()->image('k.jpg', 1200, 900)]]);
        $this->actingAs($this->owner)->post("/seller/property-card/{$this->card->id}/front", ['photo' => UploadedFile::fake()->image('f.jpg', 1600, 1000)]);
        PropertyCardThing::query()->create(['property_card_id' => $this->card->id, 'property_card_room_id' => $kitchen->id, 'name' => 'Oven', 'brand' => 'Nordvik',
            'model' => 'OV-60', 'price' => '1890', 'serial' => 'SN-4X7QK2', 'stays' => true]);
    }

    /** All the text in the PDF: its page streams are compressed. */
    private function text(string $pdf): string
    {
        preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $m);
        $out = '';
        foreach ($m[1] as $stream) {
            $plain = @gzuncompress($stream);
            $out .= $plain !== false ? $plain : '';
        }

        return $out;
    }

    public function test_with_prices_and_serial_numbers(): void
    {
        $response = $this->actingAs($this->owner)->get("/seller/property-card/{$this->card->id}/pdf?prices=1")->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->assertStringContainsString('Property Card - 7 Elm Court Seaview.pdf', (string) $response->headers->get('Content-Disposition'));
        $text = $this->text((string) $response->getContent());
        foreach (['7 Elm Court, Seaview QLD 4561', 'Kitchen', '5.4', 'Timber', 'Skirting: Oak, 120 mm', '22.7 sqm', 'Laundry: not filled in yet', 'Nordvik', 'OV-60', '1,890.00', 'SN-4X7QK2', 'It is not a valuation'] as $want) {
            $this->assertStringContainsString($want, $text, $want);
        }
        $this->assertStringContainsString('/Subtype /Image', (string) $response->getContent(), 'the photos are in it');
        $this->assertStringNotContainsString('Spare key', $text, 'notes stay only in the card');
    }

    public function test_without_prices_there_is_no_price_and_no_serial_number(): void
    {
        $text = $this->text((string) $this->actingAs($this->owner)->get("/seller/property-card/{$this->card->id}/pdf?prices=0")->assertOk()->getContent());

        $this->assertStringContainsString('Nordvik', $text);
        $this->assertStringContainsString('Without prices and serial numbers', $text);
        foreach (['1,890', '1890', 'SN-4X7QK2', 'serial SN', 'paid $'] as $private) {
            $this->assertStringNotContainsString($private, $text, $private);
        }
    }

    public function test_it_never_says_an_insurer_will_accept_it(): void
    {
        $text = strtolower($this->text((string) $this->actingAs($this->owner)->get("/seller/property-card/{$this->card->id}/pdf?prices=1")->getContent()));
        $this->assertStringNotContainsString('accepted', $text);
        $this->assertStringNotContainsString('will accept', $text);
        $this->assertStringContainsString('can help', $text);
    }

    public function test_only_the_owner_gets_the_pdf(): void
    {
        foreach ([User::factory()->create(['signed_up_as' => 'seller']), User::factory()->support()->create(), User::factory()->superAdmin()->create()] as $user) {
            $this->actingAs($user)->get("/seller/property-card/{$this->card->id}/pdf?prices=1")->assertNotFound();
        }
    }
}
