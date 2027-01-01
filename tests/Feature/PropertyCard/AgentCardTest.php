<?php

namespace Tests\Feature\PropertyCard;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\PropertyCard\AgentCards;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardFile;
use App\Domain\PropertyCard\Notifications\CardFromYourAgent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 72.8: an agent starts a card at an appraisal, sends it, and the owner takes it (or says no). */
class AgentCardTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $sam;

    private PipelineDeal $deal;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.property_card.enabled' => true, 'compliance.vault.disk' => 'cards', 'inertia.ssr.enabled' => false]);
        Storage::fake('cards');
        Notification::fake();
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'status' => AgencyStatus::Active, 'licence_state' => 'QLD']);
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
        $seaview = Suburb::factory()->create(['name' => 'Seaview', 'postcode' => '4561', 'state' => 'QLD']);
        $this->actingAs($this->sam)->post('/agent/pipeline', ['name' => 'Olive Owner', 'email' => 'Olive@Owner.test', 'address' => '12 Gull Street, Seaview', 'suburb_id' => $seaview->id, 'property_type' => 'house']);
        $this->deal = PipelineDeal::query()->sole();
    }

    private function start(array $more = [])
    {
        return $this->actingAs($this->sam)->post("/agent/pipeline/{$this->deal->id}/property-card", [
            'name' => 'Olive Owner', 'email' => 'Olive@Owner.test', 'owner_said_yes' => true, 'category' => 'residential', 'property_type' => 'house',
            'street_number' => '12', 'street_name' => 'Gull Street', 'suburb' => 'Seaview', 'state' => 'QLD', 'postcode' => '4561', 'beds' => 3, 'baths' => 2, ...$more,
        ]);
    }

    private function photo(): UploadedFile
    {
        $img = imagecreatetruecolor(1200, 900);
        for ($x = 0; $x < 1200; $x += 24) {
            imagefilledrectangle($img, $x, 0, $x + 12, 900, (int) imagecolorallocate($img, 30, 80, 60));
        }
        ob_start();
        imagejpeg($img, null, 85);

        return UploadedFile::fake()->createWithContent('k.jpg', (string) ob_get_clean());
    }

    private function olive(bool $verified = true): User
    {
        return User::factory()->create(['email' => 'olive@owner.test', 'name' => 'Olive Owner', 'email_verified_at' => $verified ? now() : null]);
    }

    public function test_the_agent_needs_the_owners_yes_then_works_on_the_card_in_their_own_back_office(): void
    {
        $this->start(['owner_said_yes' => false])->assertSessionHasErrors(['owner_said_yes' => 'Ask the owner first, then tick that they said yes.']);
        $this->assertSame(0, PropertyCard::query()->count());

        $card = PropertyCard::query()->find(basename((string) $this->start()->headers->get('Location')));
        $this->assertNotNull($card);
        $this->assertNull($card->owner_id);
        $this->assertSame('olive@owner.test', $card->invite_email);
        $this->assertNotNull($card->owner_said_yes_at);
        $this->assertSame($this->deal->id, $card->pipeline_deal_id);

        $this->get("/seller/property-card/{$card->id}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('holder.owner', 'Olive Owner')->where('holder.area', 'agent')->where('holder.sent', null)->where('drafts', []));
        $kitchen = $card->rooms()->where('kind', 'Kitchen')->sole();
        $this->get("/seller/property-card/{$card->id}/rooms/{$kitchen->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('card.shell', 'agent'));
        $this->post("/seller/property-card/{$card->id}/rooms/{$kitchen->id}/photos", ['photos' => [$this->photo()]])->assertRedirect();
        $this->assertSame(1, PropertyCardFile::query()->count());

        // Starting again opens the same card.
        $this->start();
        $this->assertSame(1, PropertyCard::query()->count());
        $this->get("/agent/pipeline/{$this->deal->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('propertyCard.card.state', 'started')->where('propertyCard.card.id', $card->id));

        // Never for the agent: helpers, the PDF, a listing.
        $this->get("/seller/property-card/{$card->id}/pdf")->assertNotFound();
        $this->post("/seller/property-card/{$card->id}/links", ['name' => 'X', 'role' => 'family', 'rooms' => [$kitchen->id], 'days' => 7])->assertNotFound();
        $this->post("/seller/property-card/{$card->id}/to-listing", ['listing' => 'x'])->assertNotFound();

        // Another agent in the same agency, and HQ, get nothing.
        $tia = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($tia)->get("/seller/property-card/{$card->id}")->assertNotFound();
        $this->actingAs(User::factory()->superAdmin()->create())->get("/seller/property-card/{$card->id}")->assertNotFound();
    }

    public function test_sent_the_owner_says_yes_and_the_agent_can_no_longer_open_it(): void
    {
        $card = PropertyCard::query()->find(basename((string) $this->start()->headers->get('Location')));
        $this->post("/seller/property-card/{$card->id}/send")->assertSessionHas('status');
        Notification::assertSentTo(new AnonymousNotifiable, CardFromYourAgent::class, fn ($n, $ch, $to) => $to->routes['mail'] === 'olive@owner.test');

        // Not confirmed yet: nothing waits for her.
        $olive = $this->olive(false);
        $this->assertCount(0, AgentCards::waitingFor($olive));
        $olive->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($olive)->get('/seller/property-card')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('waiting.0.address', '12 Gull Street, Seaview')->where('waiting.0.agent', 'Sam Agent')->where('waiting.0.agency', 'Harbour Realty'));
        $this->get("/seller/property-card/{$card->id}")->assertNotFound(); // not hers until she says yes
        $this->post("/seller/property-card/{$card->id}/answer", ['yes' => true])->assertRedirect("/seller/property-card/{$card->id}");
        $this->assertSame($olive->id, $card->refresh()->owner_id);
        $this->get("/seller/property-card/{$card->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('holder', null)->where('yourAgent.name', 'Sam Agent'));

        $this->actingAs($this->sam)->get("/seller/property-card/{$card->id}")->assertNotFound();
        $this->post("/seller/property-card/{$card->id}/send")->assertNotFound();
        $this->get("/agent/pipeline/{$this->deal->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('propertyCard.card.state', 'taken')->where('propertyCard.card.id', null));
    }

    public function test_a_prospect_without_a_suburb_gets_it_from_the_address(): void
    {
        $this->deal->forceFill(['suburb_id' => null, 'address' => '12 Gull Street, Seaview'])->save();
        $this->get("/agent/pipeline/{$this->deal->id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('propertyCard.start.suburb', 'Seaview')->where('propertyCard.start.state', 'QLD')->where('propertyCard.start.postcode', '4561'));
    }

    public function test_no_deletes_it_with_its_photos_and_nobody_else_can_answer(): void
    {
        $card = PropertyCard::query()->find(basename((string) $this->start()->headers->get('Location')));
        $kitchen = $card->rooms()->where('kind', 'Kitchen')->sole();
        $this->post("/seller/property-card/{$card->id}/rooms/{$kitchen->id}/photos", ['photos' => [$this->photo()]]);
        $this->post("/seller/property-card/{$card->id}/send");

        $someone = User::factory()->create(['signed_up_as' => 'seller', 'email_verified_at' => now()]);
        $this->actingAs($someone)->post("/seller/property-card/{$card->id}/answer", ['yes' => true])->assertNotFound();

        $this->actingAs($this->olive())->post("/seller/property-card/{$card->id}/answer", ['yes' => false])->assertRedirect('/seller/property-card');
        $this->assertNull(PropertyCard::query()->find($card->id));
        $this->assertSame(0, PropertyCardFile::query()->count());
        $this->assertSame([], Storage::disk('cards')->allFiles());
    }

    public function test_with_no_answer_it_is_deleted_after_60_days(): void
    {
        $card = PropertyCard::query()->find(basename((string) $this->start()->headers->get('Location')));
        $this->post("/seller/property-card/{$card->id}/send");
        $this->travel(59)->days();
        $this->assertSame(0, app(AgentCards::class)->prune());
        $this->travel(2)->days();
        $this->assertSame(1, app(AgentCards::class)->prune());
        $this->assertNull(PropertyCard::query()->find($card->id));
    }

    public function test_the_owner_changes_or_removes_your_agent_and_the_agent_is_not_told(): void
    {
        $card = PropertyCard::query()->find(basename((string) $this->start()->headers->get('Location')));
        $this->post("/seller/property-card/{$card->id}/send");
        $olive = $this->olive();
        $this->actingAs($olive)->post("/seller/property-card/{$card->id}/answer", ['yes' => true]);
        Notification::fake();

        $this->put("/seller/property-card/{$card->id}/agent", ['email' => 'nobody@nowhere.test'])->assertSessionHasErrors('email');
        $other = Agency::factory()->create(['name' => 'Coast Realty', 'status' => AgencyStatus::Active]);
        $ava = User::factory()->memberOf($other, AgencyRole::Agent)->create(['name' => 'Ava Coast', 'email' => 'ava@coast.test']);
        $this->put("/seller/property-card/{$card->id}/agent", ['email' => 'AVA@coast.test'])->assertSessionHas('status', 'Your agent is changed.');
        $this->get("/seller/property-card/{$card->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('yourAgent.name', 'Ava Coast')->where('yourAgent.agency', 'Coast Realty'));
        $this->actingAs($ava)->get("/seller/property-card/{$card->id}")->assertNotFound(); // shown, never opened

        $this->actingAs($olive)->put("/seller/property-card/{$card->id}/agent", ['email' => ''])->assertSessionHas('status');
        $this->assertNull($card->refresh()->agent_id);
        $this->get("/seller/property-card/{$card->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('yourAgent', null));
        Notification::assertNothingSent();
    }
}
