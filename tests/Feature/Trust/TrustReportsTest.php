<?php

namespace Tests\Feature\Trust;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\Message;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Storefront\Enums\StorefrontStatus;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Trust\Models\TrustReport;
use App\Domain\Trust\Notifications\TrustWarning;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 17.6: the report button, the trust queue and scam advice. */
class TrustReportsTest extends TestCase
{
    use RefreshDatabase;

    private const HOUSE = 'http://homes.soldly.test';

    private const SITE = 'http://harbour.stores.soldly.test';

    private User $seller;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.platform' => 'localhost']);
        Notification::fake();
        Http::fake();
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->seller = User::factory()->create(['name' => 'Sam Seller']);
        $this->admin = User::factory()->superAdmin()->withTwoFactor()->create();
    }

    private function listing(): Listing
    {
        return Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'street_number' => '12',
            'street_name' => 'Harbour Street', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095']);
    }

    private function slug(Listing $listing): string
    {
        return substr(app(PublicListings::class)->path($listing), strlen('/property/'));
    }

    public function test_anyone_can_report_a_listing_and_the_team_sees_the_evidence(): void
    {
        $listing = $this->listing();
        $url = self::HOUSE.'/property/'.$this->slug($listing).'/report';

        $this->post($url, ['reason' => 'scam'])->assertSessionHasErrors('email');
        $this->post($url, ['reason' => 'nonsense', 'email' => 'gus@example.test'])->assertSessionHasErrors('reason');
        $this->post($url, ['reason' => 'scam', 'email' => 'Gus@Example.test', 'details' => '<b>Asked</b> me to pay a holding deposit before inspecting.'])->assertSessionHas('status');

        $report = TrustReport::query()->sole();
        $this->assertSame(['listing', 'listing', $listing->id, 'gus@example.test', 'scam'], [$report->kind, $report->subject_type, $report->subject_id, $report->reporter_email, $report->reason]);
        $this->assertSame('Asked me to pay a holding deposit before inspecting.', $report->details);
        $this->assertSame('12 Harbour Street, Manly NSW 2095', $report->evidence['address'] ?? null);

        $this->get(self::HOUSE.'/staying-safe')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('storefront/safety'));

        $this->actingAs($this->admin)->get('http://localhost/admin/trust')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('reports', 1)->where('reports.0.subject', 'listing')->where('reports.0.reason', 'It looks like a scam')
            ->where('reports.0.listing', $listing->public_id)->where('reports.0.evidence.status', 'active'));
    }

    public function test_reports_are_limited_per_person_per_day(): void
    {
        config(['trust.reports_per_day' => 2]);
        $url = self::HOUSE.'/property/'.$this->slug($this->listing()).'/report';
        $reporter = User::factory()->create();

        $this->actingAs($reporter)->post($url, ['reason' => 'wrong'])->assertSessionHasNoErrors();
        $this->actingAs($reporter)->post($url, ['reason' => 'wrong'])->assertSessionHasNoErrors();
        $this->actingAs($reporter)->post($url, ['reason' => 'wrong'])->assertSessionHasErrors('reason');
        $this->assertSame(2, TrustReport::query()->count());
    }

    public function test_the_team_removes_a_listing_with_a_note_and_the_seller_is_told_why(): void
    {
        $listing = $this->listing();
        $url = self::HOUSE.'/property/'.$this->slug($listing).'/report';
        $this->post($url, ['reason' => 'fake', 'email' => 'a@example.test']);
        $this->post($url, ['reason' => 'scam', 'email' => 'b@example.test']);
        [$first, $second] = TrustReport::query()->orderBy('id')->get()->all();

        $this->actingAs($this->admin)->post("http://localhost/admin/trust/reports/{$first->id}", ['action' => 'remove'])->assertSessionHasErrors('note');
        $this->actingAs($this->admin)->post("http://localhost/admin/trust/reports/{$first->id}", ['action' => 'remove', 'note' => 'The photos are from another home.'])->assertSessionHas('status');

        $this->assertNotSame(ListingStatus::Active, $listing->refresh()->status);
        $this->assertSame(['actioned', 'removed'], [$first->refresh()->status, $first->action]);
        $this->assertSame('actioned', $second->refresh()->status); // decided together
        Notification::assertSentTo($this->seller, TrustWarning::class);

        $this->actingAs($this->admin)->post("http://localhost/admin/trust/reports/{$first->id}", ['action' => 'dismiss'])->assertStatus(422); // already decided
    }

    public function test_a_reported_message_can_be_removed_and_the_sender_warned(): void
    {
        $listing = $this->listing();
        app(ListingEnquiries::class)->receive($listing, ['name' => 'Bob Buyer', 'email' => 'bob@example.test', 'phone' => null, 'message' => 'Pay the deposit to my new account today.']);
        $conversation = Conversation::query()->where('listing_id', $listing->id)->sole();
        $message = Message::query()->where('conversation_id', $conversation->id)->where('direction', 'in')->sole();
        $url = "/seller/inbox/{$conversation->id}/messages/{$message->id}/report";

        $this->actingAs(User::factory()->create())->post($url, ['reason' => 'scam'])->assertForbidden(); // not a seller here
        $this->actingAs($this->seller)->post($url, ['reason' => 'scam', 'details' => 'Not my conveyancer.'])->assertSessionHas('status');
        $this->actingAs($this->seller)->post($url, ['reason' => 'scam'])->assertStatus(422); // once each

        $this->actingAs($this->seller)->post('/seller/inbox/'.$conversation->id.'/reply', ['body' => 'Thanks', 'channel' => 'email', 'confirm_bank_details' => false]);
        $sent = Message::query()->where('conversation_id', $conversation->id)->where('direction', 'out')->firstOrFail();
        $this->actingAs($this->seller)->post("/seller/inbox/{$conversation->id}/messages/{$sent->id}/report", ['reason' => 'scam'])->assertNotFound(); // only messages you received

        $report = TrustReport::query()->sole();
        $this->assertSame('Pay the deposit to my new account today.', $report->evidence['body'] ?? null);
        $this->actingAs($this->admin)->post("http://localhost/admin/trust/reports/{$report->id}", ['action' => 'remove', 'note' => 'Payment redirection attempt.'])->assertSessionHas('status');

        $this->assertTrue((bool) ($message->refresh()->meta['hidden'] ?? false));
        $this->assertSame('spam', $conversation->refresh()->status);
        Notification::assertSentOnDemand(TrustWarning::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'bob@example.test');
        $this->actingAs($this->seller)->get("/seller/inbox/{$conversation->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('current.messages.0.body', 'Removed by SoldSolo\'s trust team.'));
    }

    public function test_agents_and_agencies_can_be_reported_and_paused(): void
    {
        $agency = Agency::factory()->create(['name' => 'Harbour Realty', 'licence_number' => '123456', 'licence_state' => 'NSW']);
        $storefront = Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'Harbour Private Sale', 'slug' => 'harbour']);
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        $agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create(['name' => 'Alex Agent']);
        $this->actingAs($principal)->put('http://localhost/agency/storefront/team', ['members' => [['user_id' => $agent->id, 'show' => true]]])->assertSessionHasNoErrors();
        auth()->logout();

        $this->post(self::SITE."/our-team/{$principal->id}/report", ['reason' => 'fake', 'email' => 'c@example.test'])->assertNotFound(); // not on the team page
        $this->post(self::SITE."/our-team/{$agent->id}/report", ['reason' => 'harassment', 'email' => 'c@example.test'])->assertSessionHas('status');
        $this->post(self::SITE.'/report-agency', ['reason' => 'scam', 'email' => 'c@example.test'])->assertSessionHas('status');
        $this->post(self::HOUSE.'/report-agency', ['reason' => 'scam', 'email' => 'c@example.test'])->assertNotFound(); // SoldSolo's own storefront

        $agentReport = TrustReport::query()->where('subject_type', 'agent')->sole();
        $agencyReport = TrustReport::query()->where('subject_type', 'agency')->sole();
        $this->assertSame('Alex Agent', $agentReport->evidence['name'] ?? null);
        $this->assertSame('123456', $agencyReport->evidence['licence'] ?? null);

        $this->actingAs($this->admin)->post("http://localhost/admin/trust/reports/{$agentReport->id}", ['action' => 'suspend', 'note' => 'Repeated unwanted calls.'])->assertSessionHas('status');
        $this->assertFalse((bool) AgentProfile::query()->withoutGlobalScopes()->where('user_id', $agent->id)->value('show_on_storefront'));
        Notification::assertSentTo($agent, TrustWarning::class);

        $this->actingAs($this->admin)->post("http://localhost/admin/trust/reports/{$agencyReport->id}", ['action' => 'warn', 'note' => 'Check your licence details.'])->assertSessionHas('status');
        $this->assertNotSame(StorefrontStatus::Paused, $storefront->refresh()->status); // a warning changes nothing else
        Notification::assertSentTo($principal, TrustWarning::class);
    }

    public function test_a_duplicate_is_acted_on_through_the_listing_the_team_chooses(): void
    {
        $original = $this->listing();
        $copy = Listing::factory()->create(['agency_id' => null, 'seller_id' => User::factory()->create()->id, 'status' => ListingStatus::Active]);
        $report = TrustReport::query()->create(['kind' => 'duplicate_listing', 'subject_type' => 'listing', 'subject_id' => $copy->id, 'listing_id' => $copy->id, 'reason' => 'duplicate',
            'evidence' => ['listing_ids' => [$original->id, $copy->id], 'listings' => [['id' => $original->public_id, 'status' => 'active', 'by' => 'x'], ['id' => $copy->public_id, 'status' => 'active', 'by' => 'y']]]]);

        $this->actingAs($this->admin)->get('http://localhost/admin/trust')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('duplicates.0.listings.1.key', $copy->id)->has('reports', 0));
        $url = "http://localhost/admin/trust/reports/{$report->id}";
        $this->actingAs($this->admin)->post($url, ['action' => 'suspend', 'note' => 'Copied listing.'])->assertStatus(422);
        $this->actingAs($this->admin)->post($url, ['action' => 'suspend', 'note' => 'Copied listing.', 'listing' => 999999])->assertStatus(422);
        $this->actingAs($this->admin)->post($url, ['action' => 'suspend', 'note' => 'Copied listing.', 'listing' => $copy->id])->assertSessionHas('status');

        $this->assertSame(ListingStatus::Withdrawn, $copy->refresh()->status);
        $this->assertSame(ListingStatus::Active, $original->refresh()->status);
    }
}
