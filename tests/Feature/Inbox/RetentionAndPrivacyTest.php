<?php

namespace Tests\Feature\Inbox;

use App\Console\Commands\PruneConversations;
use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Contact\Contacts;
use App\Domain\Contact\Models\Contact;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inbox\Inbox;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\Message;
use App\Domain\Inspection\Inspections;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Outbox\OutboxEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class RetentionAndPrivacyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'inbox.inbound_domain' => 'in.soldly.test']);
        Notification::fake();
    }

    private function conversation(Listing $listing, string $email, string $body = 'Is it still available?', string $phone = '0412 345 678'): Conversation
    {
        $owner = Inbox::ownerFor($listing);
        $contact = app(Contacts::class)->match($owner, 'Bea Buyer', $email, $phone);
        $inbox = app(Inbox::class);

        return $inbox->receive($inbox->conversationFor($owner, $contact, $listing), $body, 'web');
    }

    public function test_message_bodies_are_deleted_two_years_after_the_sale_and_counts_are_kept(): void
    {
        $sold = Listing::factory()->create(['seller_id' => User::factory()->create()->id, 'agency_id' => null, 'status' => ListingStatus::Sold, 'sold_at' => now()->subYears(2)->subDay()]);
        $recent = Listing::factory()->create(['seller_id' => User::factory()->create()->id, 'agency_id' => null, 'status' => ListingStatus::Sold, 'sold_at' => now()->subYear()]);
        $live = Listing::factory()->create(['seller_id' => User::factory()->create()->id, 'agency_id' => null, 'status' => ListingStatus::Active, 'updated_at' => now()->subYears(3)]);
        $old = $this->conversation($sold, 'a@buyer.test', 'My budget is tight');
        $this->conversation($recent, 'b@buyer.test');
        $this->conversation($live, 'c@buyer.test');

        $this->artisan('soldly:inbox:retention')->expectsOutputToContain('Deleted message bodies in 1 conversations.')->assertSuccessful();

        $this->assertNotNull($old->fresh()?->bodies_deleted_at);
        $this->assertSame([PruneConversations::DELETED], Message::query()->where('conversation_id', $old->id)->pluck('body')->unique()->values()->all());
        $this->assertSame(0, Message::query()->where('body', 'like', '%budget%')->count());
        $this->assertSame(3, Conversation::query()->count());
        $this->assertSame(2, Message::query()->where('body', 'Is it still available?')->count());
    }

    public function test_the_soldly_team_exports_and_deletes_everything_about_a_person(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $agency = Agency::factory()->create();
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        $agencyListing = Listing::factory()->create(['agency_id' => $agency->id, 'status' => ListingStatus::Active]);
        $privateListing = Listing::factory()->create(['seller_id' => User::factory()->create()->id, 'agency_id' => null, 'status' => ListingStatus::Active]);
        $first = $this->conversation($agencyListing, 'Bea@Buyer.test', 'I would like the contract');
        $this->conversation($privateListing, 'bea@buyer.test');
        $this->conversation($privateListing, 'someone@else.test', 'Hello', '0499 888 777');
        Enquiry::factory()->create(['agency_id' => $agency->id, 'email' => 'bea@buyer.test', 'name' => 'Bea Buyer']);
        $inspection = Inspection::query()->create(['listing_id' => $agencyListing->id, 'type' => InspectionType::OpenHome, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addMinutes(30)]);
        app(Inspections::class)->book($inspection, ['name' => 'Bea Buyer'], 'web', $first->contact);

        $this->actingAs($principal)->get('/admin/privacy?q=bea@buyer.test')->assertForbidden();
        $this->actingAs($admin)->get('/admin/privacy?q=bea@buyer.test')->assertInertia(fn (AssertableInertia $p) => $p
            ->component('admin/privacy')->has('results.contacts', 2)->where('results.enquiries', 2)); // the booking is an enquiry too (Sprint 47.2)
        $this->actingAs($admin)->get('/admin/privacy?q=0412 345 678')->assertInertia(fn (AssertableInertia $p) => $p->has('results.contacts', 2));

        $export = $this->actingAs($admin)->postJson('/admin/privacy/export', ['q' => 'bea@buyer.test'])->assertOk();
        $this->assertStringContainsString('attachment;', (string) $export->headers->get('Content-Disposition'));
        $export->assertJsonCount(2, 'contacts')->assertJsonCount(2, 'conversations')->assertJsonCount(1, 'inspection_bookings')->assertJsonCount(2, 'enquiries');
        $this->assertSame('I would like the contract', $export->json('conversations.0.messages.0.body'));

        $this->actingAs($admin)->delete('/admin/privacy', ['q' => 'bea@buyer.test', 'confirm' => 'yes'])->assertSessionHasErrors('confirm');
        $this->actingAs($admin)->delete('/admin/privacy', ['q' => 'bea@buyer.test', 'confirm' => 'DELETE'])->assertSessionHas('status', 'Deleted 2 contact records and cleared 2 older enquiries.');

        $this->assertSame(['someone@else.test'], Contact::withTrashed()->pluck('email')->all());
        $this->assertSame(1, Conversation::query()->count());
        $this->assertSame(0, InspectionBooking::query()->count());
        $this->assertSame(0, Message::query()->where('body', 'like', '%contract%')->count());
        $this->assertSame(2, Enquiry::acrossAgencies()->count());
        foreach (Enquiry::acrossAgencies()->get() as $enquiry) {
            $this->assertNull($enquiry->email);
            $this->assertSame('Deleted on request', $enquiry->name);
        }
    }

    public function test_inspection_bookings_changes_and_check_ins_are_written_to_the_outbox(): void
    {
        $seller = User::factory()->create();
        $listing = Listing::factory()->create(['seller_id' => $seller->id, 'agency_id' => null, 'status' => ListingStatus::Active]);
        $inspection = Inspection::query()->create(['listing_id' => $listing->id, 'type' => InspectionType::OpenHome, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addMinutes(30)]);
        $inspections = app(Inspections::class);

        $inspections->book($inspection, ['name' => 'Bea Buyer', 'email' => 'bea@buyer.test']);
        $inspections->runningLate($inspection, 10, $seller);
        $inspections->checkIn($inspection, ['name' => 'Bea Buyer', 'email' => 'bea@buyer.test'], 'qr');
        $inspections->checkIn($inspection, ['name' => 'Bea Buyer', 'email' => 'bea@buyer.test'], 'qr'); // twice: one event
        $inspections->cancel($inspection, $seller);

        $events = OutboxEvent::query()->where('aggregate_type', 'inspection')->orderBy('id')->get();
        $this->assertSame(['inspection.booked', 'inspection.changed', 'inspection.checked_in', 'inspection.changed'], $events->pluck('event_type')->all());
        $this->assertSame('running_late', $events[1]->payload['action']);
        $this->assertSame(10, $events[1]->payload['minutes']);
        $this->assertSame(1, InspectionAttendance::query()->count());
    }
}
