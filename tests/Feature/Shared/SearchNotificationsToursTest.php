<?php

namespace Tests\Feature\Shared;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Contact\Contacts;
use App\Domain\Inbox\Inbox;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Search\GlobalSearch;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Tests\TestCase;

/** Sprint 14.7: search from anywhere, the notification bell and guided tours. */
class SearchNotificationsToursTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $agent;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'status' => AgencyStatus::Active]);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Pat Principal']);
        $this->agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Amy Agent']);
        $this->other = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Olly Other']);
    }

    private function listing(User $agent, string $number, string $street): Listing
    {
        return Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $agent->id, 'status' => ListingStatus::Active,
            'street_number' => $number, 'street_name' => $street, 'suburb_name' => 'Manly', 'display_street_address' => true]);
    }

    public function test_search_finds_listings_people_by_phone_and_prospects_within_permissions(): void
    {
        $mine = $this->listing($this->agent, '12', 'Smith Street');
        $theirs = $this->listing($this->other, '14', 'Smith Street');
        $owner = ['agency_id' => $this->agency->id, 'owner_user_id' => null];
        $bella = app(Contacts::class)->match($owner, 'Bella Buyer', 'bella@example.test', '0412 345 678');
        $hugo = app(Contacts::class)->match($owner, 'Hugo Hidden', 'hugo@example.test', '0412 345 999');
        $inbox = app(Inbox::class);
        $inbox->receive($inbox->conversationFor($owner, $bella, $mine), 'Hi', 'email', 'contact', [], null, notify: false);
        $inbox->receive($inbox->conversationFor($owner, $hugo, $theirs), 'Hello', 'email', 'contact', [], null, notify: false);
        PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->agent->id, 'name' => 'Kim Smith', 'address' => '5 Hill Street', 'stage' => 'new', 'source' => 'manual', 'phone' => '0499 111 222']);

        $groups = collect($this->actingAs($this->agent)->getJson('/search?area=agent&q=smith')->assertOk()->json('groups'))->keyBy('group');
        $this->assertCount(1, $groups['Listings']['items']);
        $this->assertStringStartsWith('12 Smith Street', $groups['Listings']['items'][0]['label']);
        $this->assertSame("/agent/offers/{$mine->public_id}", $groups['Listings']['items'][0]['href']);
        $this->assertSame('Kim Smith', $groups['Prospects']['items'][0]['label']);
        $this->assertArrayNotHasKey('Contacts', $groups->all()); // agents find people through their inbox

        // Phone numbers match with or without spaces, and as +61.
        foreach (['0412345678', '0412 345 678', '+61 412 345 678'] as $phone) {
            $people = collect($this->actingAs($this->agent)->getJson('/search?area=agent&q='.urlencode($phone))->json('groups'))->keyBy('group');
            $this->assertSame(['Bella Buyer'], array_column($people['Conversations']['items'], 'label'));
        }
        $this->assertSame([], $this->actingAs($this->agent)->getJson('/search?area=agent&q=hugo')->json('groups'));

        $agency = collect($this->actingAs($this->principal)->getJson('/search?area=agency&q=hugo')->json('groups'))->keyBy('group');
        $this->assertSame("/agency/contacts/{$hugo->id}", $agency['Contacts']['items'][0]['href']);
        $this->actingAs($this->agent)->getJson('/search?area=agency&q=hugo')->assertForbidden();
        $this->assertSame('412345678', GlobalSearch::phoneDigits('0412 345 678'));
        $this->assertNull(GlobalSearch::phoneDigits('12 Smith'));
    }

    public function test_emails_also_appear_in_the_notification_bell(): void
    {
        $this->agent->notify(new class extends Notification
        {
            /** @return list<string> */
            public function via(object $notifiable): array
            {
                return ['mail'];
            }

            public function toMail(object $notifiable): MailMessage
            {
                return (new MailMessage)->subject('New offer on 12 Smith Street')->line('**Bella Buyer** offered $900,000.')->action('Open the offers', url('/agent/offers/abc'));
            }
        });
        $this->agent->notify(new ResetPassword('token')); // sign-in emails stay out of the bell

        $this->actingAs($this->agent)->get('/agent')->assertOk()->assertInertia(fn ($page) => $page->where('notificationsUnread', 1));
        $latest = $this->actingAs($this->agent)->getJson('/notifications/latest')->assertOk()->assertJsonPath('unread', 1);
        $this->assertSame('New offer on 12 Smith Street', $latest->json('items.0.title'));
        $this->assertSame('Bella Buyer offered $900,000.', $latest->json('items.0.body'));
        $this->assertSame('/agent/offers/abc', $latest->json('items.0.url'));

        $id = $latest->json('items.0.id');
        $this->actingAs($this->other)->get("/notifications/{$id}")->assertNotFound();
        $this->actingAs($this->agent)->get("/notifications/{$id}")->assertRedirect('/agent/offers/abc');
        $this->actingAs($this->agent)->getJson('/notifications/latest')->assertJsonPath('unread', 0)->assertJsonPath('items.0.read', true);
        $this->actingAs($this->agent)->get('/notifications')->assertOk()->assertInertia(fn ($page) => $page->component('notifications')->where('unread', 0)->has('notifications', 1));
        $this->actingAs($this->agent)->post('/notifications/read-all')->assertRedirect();
    }

    public function test_finished_tours_are_remembered(): void
    {
        $this->actingAs($this->agent)->get('/agent')->assertInertia(fn ($page) => $page->where('toursSeen', []));
        $this->actingAs($this->agent)->post('/tours/agent/seen')->assertRedirect();
        $this->actingAs($this->agent)->post('/tours/agent/seen');
        $this->assertSame(['agent'], $this->agent->fresh()?->tours_seen);
        $this->actingAs($this->agent)->post('/tours/admin/seen')->assertNotFound();
        $this->actingAs($this->agent)->get('/agent')->assertInertia(fn ($page) => $page->where('toursSeen', ['agent']));
    }
}
