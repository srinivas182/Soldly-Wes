<?php

namespace Tests\Feature\PropertyCard;

use App\Domain\PropertyCard\CardChoices;
use App\Domain\PropertyCard\CardToSre;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardFile;
use App\Domain\PropertyCard\Models\PropertyCardThing;
use App\Domain\PropertyCard\PropertyCards;
use App\Domain\Shared\Http\SafeUrl;
use App\Domain\Sre\SreConnect;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 72.9: "Keep my card on SRE too": off by default, the yes, photos before the link, SRE failing. */
class SreCardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private PropertyCard $card;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.property_card.enabled' => true, 'features.property_card_sre.enabled' => true, 'compliance.vault.disk' => 'cards', 'inertia.ssr.enabled' => false,
            'sre.base_url' => 'https://sre.test', 'sre.connect_redirect_uris' => ['https://sre.test/back']]);
        Storage::fake('cards');
        $this->app->instance(SafeUrl::class, new SafeUrl(fn (string $host): array => ['93.184.216.34']));
        Http::fake(['https://sre.test/api/*' => Http::response('', 202)]);
        $result = app(SreConnect::class)->install(User::factory()->superAdmin()->create(), ['https://sre.test/back'], 'https://sre.test/api/news');
        $this->secret = (string) ($result['secrets']['webhook'] ?? '');
        $this->owner = User::factory()->create(['signed_up_as' => 'seller', 'email' => 'lucy@seller.test']);
        $this->card = app(PropertyCards::class)->start($this->owner, ['category' => 'residential', 'property_type' => 'townhouse', 'street_number' => '7', 'street_name' => 'Elm Court',
            'suburb' => 'Seaview', 'state' => 'QLD', 'postcode' => '4561', 'beds' => 3, 'baths' => 2]);
        $kitchen = $this->card->rooms()->where('kind', 'Kitchen')->sole();
        $kitchen->update(['long_m' => 5.4, 'wide_m' => 4.2, 'floor' => 'Timber', 'notes' => 'Tap drips', 'extras' => [['name' => 'Skirting', 'value' => 'Oak, 120 mm']]]);
        $this->actingAs($this->owner)->post("/seller/property-card/{$this->card->id}/front", ['photo' => $this->photo('f')]);
        $this->post("/seller/property-card/{$this->card->id}/rooms/{$kitchen->id}/photos", ['photos' => [$this->photo('a'), $this->photo('b')]]);
        $oven = PropertyCardThing::query()->create(['property_card_id' => $this->card->id, 'property_card_room_id' => $kitchen->id, 'name' => 'Oven', 'brand' => 'Nordvik',
            'price' => '1890', 'serial' => 'SN-4X7QK2', 'stays' => true]);
        $this->post("/seller/property-card/{$this->card->id}/things/{$oven->id}/receipt", ['receipt' => UploadedFile::fake()->createWithContent('r.pdf', "%PDF-1.4\n%%EOF")]);
    }

    private function photo(string $n): UploadedFile
    {
        $img = imagecreatetruecolor(1000, 750);
        for ($x = 0; $x < 1000; $x += 20) {
            imagefilledrectangle($img, $x, 0, $x + 10, 750, (int) imagecolorallocate($img, 40, 90, 60));
        }
        ob_start();
        imagejpeg($img, null, 85);

        return UploadedFile::fake()->createWithContent("{$n}.jpg", (string) ob_get_clean());
    }

    private function fakeSre(int $card = 201, int $photo = 201): void
    {
        Http::swap(new Factory); // each call starts from a clean fake
        Http::fake([
            'https://sre.test/soldly/cards' => Http::response($card === 201 ? ['id' => 7, 'link' => 'https://sre.test/property-card/soldly/abc', 'ends_at' => now()->addDays(30)->toIso8601String()] : [], $card),
            'https://sre.test/soldly/cards/7/photos' => Http::response(['ok' => true], $photo),
        ]);
    }

    public function test_off_by_default_nothing_shows_and_the_door_is_closed(): void
    {
        config(['features.property_card_sre.enabled' => false]);
        $this->get("/seller/property-card/{$this->card->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('sre', null));
        $this->post("/seller/property-card/{$this->card->id}/sre", ['agree' => true])->assertNotFound();
    }

    public function test_the_yes_then_the_card_then_every_photo_and_only_then_the_link(): void
    {
        $this->fakeSre();
        $this->get("/seller/property-card/{$this->card->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('sre.photos', 3)->where('sre.link', null)
            ->where('sre.agreement', 'Send my Property Card, with photos and prices, to Social Real Estate. I open it there with my own sign-in.'));
        $this->post("/seller/property-card/{$this->card->id}/sre", [])->assertSessionHasErrors(['agree' => 'Tick the box to say yes first.']);
        Http::assertNothingSent();

        $this->post("/seller/property-card/{$this->card->id}/sre", ['agree' => true])->assertSessionHas('status');
        $card = $this->card->refresh();
        $this->assertNotNull($card->sre_agreed_at);
        $this->assertSame('sent', $card->sre_status);
        $this->assertSame(3, $card->sre_photos);

        $calls = Http::recorded()->map(fn ($pair) => $pair[0])->values();
        $this->assertCount(4, $calls); // the card, then three photos
        /** @var Request $first */
        $first = $calls[0];
        $this->assertSame('https://sre.test/soldly/cards', $first->url());
        [$t, $v] = array_map(fn ($p) => explode('=', $p, 2)[1], explode(',', $first->header('Soldly-Signature')[0]));
        $this->assertSame(hash_hmac('sha256', $t.'.'.$first->body(), $this->secret), $v);
        $body = $first->data();
        $this->assertSame($this->card->id, $body['id']);
        $this->assertSame('lucy@seller.test', $body['email']);
        $this->assertSame('Townhouse', $body['home']['category']);
        $kitchen = collect($body['rooms'])->search(fn ($r) => $r['kind'] === 'Kitchen');
        $this->assertSame([['name' => 'Skirting', 'value' => 'Oak, 120 mm']], $body['rooms'][$kitchen]['extras']);
        $this->assertSame('Tap drips', $body['rooms'][$kitchen]['notes']);
        $this->assertSame(['room' => $kitchen, 'name' => 'Oven', 'brand' => 'Nordvik', 'model' => null, 'power' => null, 'serial' => 'SN-4X7QK2', 'paid' => 1890,
            'bought_on' => null, 'warranty_until' => null, 'stays' => true], $body['things'][0]);
        $this->assertStringNotContainsString('receipt', strtolower($first->body()));
        $this->assertNull($calls[1]->data()['room']); // the front
        $this->assertSame($kitchen, $calls[2]->data()['room']);
        $this->assertNotFalse(base64_decode((string) $calls[3]->data()['photo'], true));
        // The receipt never goes: three photos, no PDF.
        $this->assertSame(1, PropertyCardFile::query()->where('kind', 'receipt')->count());

        $this->get("/seller/property-card/{$this->card->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('sre.status', 'sent')->where('sre.link', 'https://sre.test/property-card/soldly/abc'));
    }

    public function test_a_photo_that_fails_means_no_link_and_the_card_here_is_safe(): void
    {
        $this->fakeSre(201, 500);
        $this->post("/seller/property-card/{$this->card->id}/sre", ['agree' => true]);
        $card = $this->card->refresh();
        $this->assertSame('failed', $card->sre_status);
        $this->assertSame('closed', $card->sre_problem);
        $this->assertNull(CardToSre::link($card));
        $this->get("/seller/property-card/{$this->card->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('sre.link', null)->where('sre.status', 'failed'));
        $this->assertSame(3, PropertyCardFile::query()->whereIn('kind', ['front', 'photo'])->count());
    }

    public function test_sre_off_down_or_refusing(): void
    {
        $send = function (): PropertyCard {
            $this->card->refresh()->forceFill(['sre_agreed_at' => now(), 'sre_status' => 'sending'])->save();
            app(CardToSre::class)->send($this->card);

            return $this->card->refresh();
        };
        foreach ([404 => 'closed', 401 => 'closed', 503 => 'closed', 422 => 'refused'] as $status => $problem) {
            $this->fakeSre($status);
            $card = $send();
            $this->assertSame(['failed', $problem], [$card->sre_status, $card->sre_problem], "status {$status}");
        }
        Http::swap(new Factory);
        Http::fake(fn () => throw new ConnectionException('down'));
        $this->assertSame('closed', $send()->sre_problem);
        $this->get("/seller/property-card/{$this->card->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('sre.status', 'failed')->where('sre.problem', 'closed')->where('sre.link', null));

        // Sent again later, it works, with a new link.
        $this->fakeSre();
        $this->post("/seller/property-card/{$this->card->id}/sre", ['agree' => true]);
        $this->assertSame('sent', $this->card->refresh()->sre_status);
    }

    public function test_only_the_owner_and_every_card_type_is_one_sre_takes(): void
    {
        $this->actingAs(User::factory()->create(['signed_up_as' => 'seller']))->post("/seller/property-card/{$this->card->id}/sre", ['agree' => true])->assertNotFound();
        foreach (['residential', 'commercial'] as $category) {
            foreach (array_keys(CardChoices::types($category)) as $type) {
                $this->assertTrue(CardToSre::takes(new PropertyCard(['category' => $category, 'property_type' => $type])), $type);
            }
        }
        $this->assertSame(['House', 'Unit', 'Apartment', 'Townhouse', 'Villa', 'Duplex', 'Terrace', 'Studio', 'Flat', 'Acreage', 'Block of units', 'Retirement', 'Serviced apartment', 'Warehouse conversion', 'Other'],
            array_values(CardChoices::HOME_TYPES));
        $this->assertSame(['Offices', 'Retail', 'Industrial / Warehouse', 'Showrooms / Bulky goods', 'Hotel / Leisure', 'Medical / Consulting'],
            array_values(CardChoices::COMMERCIAL_TYPES));
    }
}
