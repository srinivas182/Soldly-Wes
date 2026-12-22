<?php

namespace Tests\Feature\Dashboard;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Booking\Booking;
use App\Domain\Contact\Models\Contact;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Leads\Models\PipelineDeal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 53.4 (owner test 1f): counts on the menu item that opens what is waiting. */
class MenuCountsTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $jess;

    private User $sam;

    private User $aisha;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->agency = Agency::factory()->create();
        $this->jess = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Jess']);
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam']);
        $this->aisha = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Aisha']);
    }

    private function contact(string $name): Contact
    {
        return Contact::query()->withoutGlobalScopes()->create(['agency_id' => $this->agency->id, 'name' => $name, 'email' => Str::slug($name).'@x.test', 'kind' => 'buyer', 'source' => 'storefront']);
    }

    /** A website message or chatbot hand-over waiting for a reply. */
    private function waiting(User $agent, string $name): Conversation
    {
        return Conversation::query()->create(['agency_id' => $this->agency->id, 'contact_id' => $this->contact($name)->id, 'assigned_to' => $agent->id, 'status' => 'open',
            'last_channel' => 'web', 'subject' => 'Website message', 'reply_token' => Str::random(20), 'waiting_since' => now()->subMinutes(5), 'last_message_at' => now()]);
    }

    /** Booked through the website bot or the agent's booking page. */
    private function booking(User $agent, string $kind, string $name): Booking
    {
        $start = now()->addDays(2)->startOfHour();

        return Booking::query()->create(['agency_id' => $this->agency->id, 'user_id' => $agent->id, 'contact_id' => $this->contact($name)->id, 'kind' => $kind,
            'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes(30), 'address' => $kind === 'appraisal' ? '3 Wren St' : null, 'token' => Str::random(40), 'source' => 'website_bot']);
    }

    /** @return array<string, int> */
    private function counts(User $user, string $path): array
    {
        $counts = [];
        $this->actingAs($user)->get("http://localhost{$path}")->assertOk()->assertInertia(function (AssertableInertia $page) use (&$counts) {
            $counts = (array) $page->toArray()['props']['menuCounts'];

            return $page;
        });

        return $counts;
    }

    public function test_the_agency_sees_leads_messages_and_appraisals_booked_on_the_right_items(): void
    {
        PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->sam->id, 'name' => 'Kim Park', 'address' => '12 Wren St', 'source' => 'appraisal_request', 'stage' => 'new']);
        $this->waiting($this->sam, 'Chloe Martin');
        $this->waiting($this->aisha, 'Lee Wong');
        $this->booking($this->sam, 'appraisal', 'Ravi Shah');
        $this->booking($this->sam, 'call', 'Mia Ross');

        $this->assertSame(['leads' => 3, 'inbox' => 2, 'pipeline' => 1], $this->counts($this->jess, '/agency'));

        // Opening the pipeline clears the appraisal booked; a new one shows again.
        $this->assertArrayNotHasKey('pipeline', $this->counts($this->jess, '/agency/pipeline'));
        $this->assertArrayNotHasKey('pipeline', $this->counts($this->jess, '/agency'));
        $this->travel(1)->minutes();
        $this->booking($this->aisha, 'appraisal', 'Noah Kerr');
        $this->assertSame(1, $this->counts($this->jess, '/agency')['pipeline'] ?? null);

        // A reply clears the message from the counts.
        Conversation::query()->where('assigned_to', $this->aisha->id)->update(['waiting_since' => null]);
        $this->assertSame(['leads' => 2, 'inbox' => 1], array_intersect_key($this->counts($this->jess, '/agency'), ['leads' => 1, 'inbox' => 1]));
    }

    public function test_agents_see_their_own_including_new_bookings_until_they_open_bookings(): void
    {
        PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->aisha->id, 'name' => 'Not Sams', 'address' => '1 Road', 'source' => 'manual', 'stage' => 'new']);
        $this->waiting($this->sam, 'Chloe Martin');
        $this->booking($this->sam, 'call', 'Mia Ross');
        $this->booking($this->sam, 'appraisal', 'Ravi Shah');
        $this->booking($this->aisha, 'call', 'Not for Sam');

        $this->assertSame(['leads' => 1, 'inbox' => 1, 'pipeline' => 1, 'bookings' => 2], $this->counts($this->sam, '/agent'));
        $this->assertArrayNotHasKey('bookings', $this->counts($this->sam, '/agent/bookings'));
        $this->assertSame(['leads' => 1, 'inbox' => 1, 'pipeline' => 1], $this->counts($this->sam, '/agent'));
    }

    public function test_counts_are_only_for_the_back_office(): void
    {
        $this->waiting($this->sam, 'Chloe Martin');
        $this->actingAs($this->jess)->get('http://localhost/settings/profile')->assertInertia(fn (AssertableInertia $page) => $page->where('menuCounts', []));
    }
}
