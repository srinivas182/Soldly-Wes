<?php

namespace Tests\Feature\Leads;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agent\Models\Task;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Contact\Models\Contact;
use App\Domain\Leads\FollowUpWords;
use App\Domain\Leads\Models\PipelineDeal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 50.7: quick add from anywhere, matched to existing contacts, and filled in from a few words. */
class QuickAddTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $sam;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency = Agency::factory()->create(['status' => AgencyStatus::Active]);
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
    }

    public function test_a_seller_becomes_a_prospect_linked_to_one_contact(): void
    {
        $kim = Contact::query()->withoutGlobalScopes()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->sam->id, 'name' => 'Kim Park', 'mobile' => '+61412555222', 'kind' => 'buyer', 'source' => 'manual']);
        $this->actingAs($this->sam)->getJson('http://localhost/agent/quick-add/match?phone=0412%20555%20222')->assertOk()->assertJsonPath('matches.0.name', 'Kim Park');

        $this->actingAs($this->sam)->post('http://localhost/agent/quick-add', ['type' => 'seller', 'name' => 'Kim Park', 'phone' => '0412 555 222', 'address' => '12 Wren Street',
            'note' => 'Wants to sell in March', 'follow_up' => 'Call back', 'due' => '2027-01-08'])->assertRedirect()->assertSessionHas('status', 'Kim Park added to your pipeline.');

        $deal = PipelineDeal::query()->sole();
        $this->assertSame([$kim->id, 'new', 'Call back', $this->sam->id], [$deal->contact_id, $deal->stage, $deal->next_action, $deal->agent_id]);
        $this->assertSame('2027-01-08 09:00', $deal->next_action_at?->setTimezone('Australia/Sydney')->format('Y-m-d H:i'));
        $this->assertSame(1, Contact::query()->withoutGlobalScopes()->count(), 'One person, one contact.');
    }

    public function test_a_buyer_becomes_a_contact_with_a_note_and_a_follow_up_task(): void
    {
        $this->actingAs($this->sam)->post('http://localhost/agent/quick-add', ['type' => 'buyer', 'name' => 'Bea Buyer', 'email' => 'bea@buyer.test', 'note' => 'Wants 3 bedrooms in Belmont', 'follow_up' => 'Send Belmont listings'])
            ->assertSessionHas('status', 'Bea Buyer added to your contacts.');
        $bea = Contact::query()->withoutGlobalScopes()->sole();
        $this->assertSame('buyer', $bea->kind);
        $this->assertStringContainsString('Wants 3 bedrooms in Belmont', (string) $bea->notes);
        $this->assertSame(['Send Belmont listings'], Task::query()->pluck('title')->all());
        $this->assertSame(0, PipelineDeal::query()->count());

        $this->actingAs($this->sam)->post('http://localhost/agent/quick-add', ['type' => 'seller', 'name' => 'No Way'])->assertSessionHasErrors(['address']);
        $this->actingAs($this->sam)->post('http://localhost/agent/quick-add', ['type' => 'buyer', 'name' => 'No Contact'])->assertSessionHasErrors(['phone']);
    }

    public function test_a_few_words_fill_in_the_form_without_saving_anything(): void
    {
        $ai = new FakeAiClient;
        $this->app->instance(AiClient::class, $ai);
        $ai->push((string) json_encode(['type' => 'seller', 'name' => 'Kim Park', 'phone' => null, 'email' => null, 'address' => '12 Wren Street', 'note' => 'Wants to sell in March.', 'follow_up' => 'Call back', 'due' => '2027-01-08']));

        $this->actingAs($this->sam)->postJson('http://localhost/agent/copilot/quick-add', ['text' => 'met kim at 12 wren st wants to sell march call friday'])
            ->assertOk()->assertJsonPath('request.json.address', '12 Wren Street')->assertJsonPath('request.json.type', 'seller');
        $this->assertSame(0, PipelineDeal::query()->count());
        $this->assertSame(0, Contact::query()->withoutGlobalScopes()->count());
    }

    /** Sprint 54.1 (QA, 22 Dec 2026): "call back Friday" in the note becomes the follow-up, and shows as coming up. */
    public function test_a_call_back_day_in_the_note_becomes_the_follow_up_and_shows_as_coming_up(): void
    {
        $this->travelTo(Carbon::parse('2026-12-22 10:00', 'Australia/Sydney')); // a Tuesday
        $this->actingAs($this->sam)->post('http://localhost/agent/quick-add', ['type' => 'seller', 'name' => 'Mia Ross', 'phone' => '0412 555 333', 'address' => '14 Wren St',
            'note' => 'Selling in spring, call back Friday'])->assertSessionHasNoErrors();
        $deal = PipelineDeal::query()->sole();
        $this->assertSame('Call back', $deal->next_action);
        $this->assertSame('2026-12-25 09:00', $deal->next_action_at?->setTimezone('Australia/Sydney')->format('Y-m-d H:i'));

        $this->actingAs($this->sam)->get('http://localhost/agent/call-list')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('upcoming.0.name', 'Mia Ross')->where('upcoming.0.what', 'Call back')->where('upcoming.0.when', 'Friday 25 Dec'));

        // On Friday it is in Who to call today.
        $this->travelTo(Carbon::parse('2026-12-25 08:00', 'Australia/Sydney'));
        $this->actingAs($this->sam)->get('http://localhost/agent/call-list')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('people.0.contact.name', 'Mia Ross')->where('upcoming', []));

        // A note without a call and a day stays a note.
        $this->assertNull(FollowUpWords::fromNote('Selling in spring, lovely garden'));
        $this->assertNotNull(FollowUpWords::fromNote('Ring her tomorrow about the price'));
        $this->assertSame('2026-12-28', FollowUpWords::fromNote('phone them on Monday', Carbon::parse('2026-12-25 12:00', 'Australia/Sydney'))['due']->setTimezone('Australia/Sydney')->toDateString());
    }
}
