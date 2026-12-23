<?php

namespace Tests\Feature\Dashboard;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Compliance\Models\ComplianceItem;
use App\Domain\Contact\Contacts;
use App\Domain\Contact\Models\Contact;
use App\Domain\Inbox\Inbox;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Inspection\Models\InspectionRequest;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Listing\Review\ListingReview;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Models\User;
use Database\Seeders\PortalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ActionDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 09:00', 'Australia/Sydney')); // Thursday
        config(['inertia.ssr.enabled' => false, 'inbox.inbound_domain' => 'in.soldly.test', 'soldly.domains.house' => 'homes.soldly.test']);
        Notification::fake();
        $this->seed(PortalSeeder::class);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function buyerWrites(Listing $listing, string $name, int $minutesAgo): Conversation
    {
        $owner = Inbox::ownerFor($listing);
        $contact = app(Contacts::class)->match($owner, $name, Str::slug($name).'@buyer.test', null);
        $inbox = app(Inbox::class);
        Carbon::setTestNow(now()->subMinutes($minutesAgo));
        $conversation = $inbox->receive($inbox->conversationFor($owner, $contact, $listing), 'Is it still available?', 'web');
        Carbon::setTestNow(now()->addMinutes($minutesAgo));

        return $conversation;
    }

    private function inspection(Listing $listing, string $start, ?int $host = null): Inspection
    {
        $at = Carbon::parse($start, 'Australia/Sydney')->utc();

        return Inspection::query()->create(['listing_id' => $listing->id, 'type' => InspectionType::OpenHome, 'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(30), 'host_user_id' => $host]);
    }

    private function attended(Inspection $inspection, string $name, array $extra = []): InspectionAttendance
    {
        $contact = app(Contacts::class)->match(Inbox::ownerFor($inspection->listing), $name, Str::slug($name).'@buyer.test', null);

        return InspectionAttendance::query()->create(['listing_id' => $inspection->listing_id, 'inspection_id' => $inspection->id, 'contact_id' => $contact->id, 'method' => 'qr',
            'feedback_token' => Str::random(40), 'checked_in_at' => $inspection->starts_at->copy()->addMinutes(5), ...$extra]);
    }

    public function test_the_seller_sees_todays_actions_first_then_the_week_next_inspection_and_feedback(): void
    {
        $seller = User::factory()->create();
        $listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $seller->id, 'status' => ListingStatus::Active, 'listed_at' => now()->subDays(10),
            'street_number' => '12', 'street_name' => 'Harbour St', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095']);
        foreach (['nsw_contract', 'nsw_pool'] as $rule) { // the contract is ready (Sprint 8 checklist)
            ComplianceItem::query()->create(['listing_id' => $listing->id, 'rule' => $rule, 'status' => 'done', 'done_at' => now()]);
        }
        $this->buyerWrites($listing, 'Bea Buyer', 130);
        $this->buyerWrites($listing, 'Cal Buyer', 20);
        $contact = Contact::query()->where('email', 'cal-buyer@buyer.test')->firstOrFail();
        InspectionRequest::query()->create(['listing_id' => $listing->id, 'contact_id' => $contact->id, 'preferred_times' => 'Friday after 5pm']);
        $saturday = $this->inspection($listing, '2026-12-11 17:00');
        InspectionBooking::query()->create(['inspection_id' => $saturday->id, 'contact_id' => $contact->id, 'status' => 'booked', 'source' => 'web', 'people' => 2, 'token' => Str::random(32)]);
        $last = $this->inspection($listing, '2026-12-08 11:00');
        $this->attended($last, 'Dee Buyer', ['interest' => 'hot', 'feedback' => ['opinion' => 'love', 'comments' => 'Lovely light.'], 'feedback_at' => now()->subDay()]);
        $this->attended($last, 'Eli Buyer', ['feedback' => ['opinion' => 'not_for_me'], 'feedback_at' => now()->subDay(), 'share_with_seller' => false]);

        // Views: counted once per visitor per day; bots and the seller are not counted.
        $page = 'http://homes.soldly.test'.app(PublicListings::class)->path($listing);
        $browser = ['User-Agent' => 'Mozilla/5.0 (iPhone)'];
        $this->get($page, $browser)->assertOk();
        $this->get($page, $browser)->assertOk();
        $this->flushSession();
        $this->get($page, $browser)->assertOk();
        $this->get($page, ['User-Agent' => 'Googlebot/2.1'])->assertOk();
        $this->actingAs($seller)->get($page, $browser)->assertOk();
        $this->assertSame(2, (int) DB::table('listing_views')->sum('views'));
        DB::table('listing_portal_stats')->insert(['listing_id' => $listing->id, 'portal_id' => Portal::query()->firstOrFail()->id, 'date' => '2026-12-09', 'views' => 40, 'saves' => 3]);

        $this->actingAs($seller)->get('/seller')->assertInertia(fn (AssertableInertia $p) => $p
            ->component('areas/seller/home')
            ->where('actions.0.key', 'reply')
            ->where('actions.0.title', 'Reply to 2 buyers')
            ->where('actions.0.tone', 'red')
            ->where('actions.0.detail', 'Waiting longest: Bea Buyer, 2 h (12 Harbour St, Manly NSW 2095)')
            ->where('actions.0.href', '/seller/inbox?status=open')
            ->where('actions.1.title', '1 private inspection request')
            ->where('actions.1.detail', 'Cal Buyer would like: Friday after 5pm')
            ->where('actions.2.title', 'Fri 11 Dec, 5:00–5:30pm: 2 people booked')
            ->where('actions.2.href', "/seller/inspections/{$saturday->id}")
            ->where('actions.3.title', 'Follow up 1 interested buyer')
            ->where('actions.3.detail', 'Dee Buyer (from recent inspections)')
            ->where('week.views', 2)
            ->where('week.portal_views', 40)
            ->where('week.saves', 3)
            ->where('week.enquiries', 2)
            ->where('week.attendees', 2)
            ->where('nextInspection.booked', 2)
            ->where('feedback.count', 2)
            ->where('feedback.opinions.0', ['label' => 'Loved it', 'count' => 1])
            ->where('feedback.comments', ['Lovely light.']));

        // Replying to Dee clears the follow-up.
        $dee = $this->buyerWrites($listing, 'Dee Buyer', 1);
        $this->actingAs($seller)->post("/seller/inbox/{$dee->id}/reply", ['body' => 'Thanks for coming, Dee.'])->assertSessionHasNoErrors();
        $this->actingAs($seller)->get('/seller')->assertInertia(fn (AssertableInertia $p) => $p->where('actions', fn ($actions) => collect($actions)->where('key', 'follow-up')->isEmpty()));
    }

    public function test_the_agency_sees_who_is_waiting_todays_inspections_by_agent_fixes_and_approvals(): void
    {
        $agency = Agency::factory()->create();
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create(['name' => 'Pam Principal']);
        $sam = User::factory()->memberOf($agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
        $ava = User::factory()->memberOf($agency, AgencyRole::Agent)->create(['name' => 'Ava Agent']);
        $samListing = Listing::factory()->create(['agency_id' => $agency->id, 'lead_agent_id' => $sam->id, 'state' => 'QLD', 'status' => ListingStatus::Active, 'listed_at' => now()->subDays(5)]);
        $avaListing = Listing::factory()->create(['agency_id' => $agency->id, 'lead_agent_id' => $ava->id, 'state' => 'QLD', 'status' => ListingStatus::Active, 'listed_at' => now()->subDays(5)]);
        $this->buyerWrites($samListing, 'Bea Buyer', 300);
        $this->buyerWrites($avaListing, 'Cal Buyer', 30);
        $this->inspection($samListing, '2026-12-10 12:00');
        $this->inspection($avaListing, '2026-12-10 16:00', $ava->id);
        $this->inspection($avaListing, '2026-12-11 16:00', $ava->id); // tomorrow: not today
        ListingPortalState::query()->create(['listing_id' => $avaListing->id, 'portal_id' => Portal::query()->firstOrFail()->id, 'status' => PortalListingStatus::Rejected, 'last_error' => 'Missing floor plan']);
        ListingReview::query()->create(['listing_id' => $samListing->id, 'agency_id' => $agency->id, 'status' => 'pending', 'submitted_at' => now(), 'due_at' => now()->addDay()]);

        $this->actingAs($principal)->get('/agency')->assertInertia(fn (AssertableInertia $p) => $p
            ->component('areas/agency/home')
            ->where('actions.0.title', 'Reply to 2 buyers')
            ->where('waiting.0.name', 'Bea Buyer')
            ->where('waiting.0.minutes', 300)
            ->where('waiting.1.name', 'Cal Buyer')
            ->has('today', 2)
            ->where('today.0.host', 'Sam Agent')
            ->where('today.1.host', 'Ava Agent')
            ->where('today.1.inspections.0.when', 'Thu 10 Dec, 3:00–3:30pm') // Brisbane time: no daylight saving
            ->where('actions', fn ($actions) => collect($actions)->contains(fn ($a) => str_starts_with($a['title'], 'Fix ') && str_contains($a['detail'], 'Missing floor plan'))
                && collect($actions)->contains(fn ($a) => $a['title'] === 'Approve 1 listing' && $a['href'] === '/agency/approvals'))
            ->where('week.enquiries', 2));

        // The agent sees only their own listings and conversations, and no agency-wide fixes.
        $this->actingAs($sam)->get('/agent')->assertInertia(fn (AssertableInertia $p) => $p
            ->component('areas/agent/home')
            ->where('actions.0.title', 'Reply to Bea Buyer')
            ->has('waiting', 1)
            ->has('today', 1)
            ->where('today.0.host', 'Sam Agent')
            ->where('actions', fn ($actions) => collect($actions)->every(fn ($a) => ! str_starts_with($a['title'], 'Fix ') && ! str_starts_with($a['title'], 'Approve')))
            ->where('week.enquiries', 1));
    }

    /** Sprint 58.3 (owner, 23 Dec 2026): the agency's website link on the dashboard. */
    public function test_the_dashboard_links_to_the_agencys_website(): void
    {
        $agency = Agency::factory()->create();
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        $this->actingAs($principal)->get('/agency')->assertInertia(fn (AssertableInertia $p) => $p->where('website', null));

        $sf = Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'Bay Homes', 'slug' => 'bay-homes']);
        $this->actingAs($principal)->get('/agency')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('website.url', $sf->url())->where('website.live', $sf->isActive()));
    }
}
