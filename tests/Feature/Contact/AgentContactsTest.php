<?php

namespace Tests\Feature\Contact;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Contact\Import\ContactImport;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Models\ContactActivity;
use App\Domain\Contact\Workspace\CallList;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 33.1: every agent's contacts, a timeline for each, and who to call today. */
class AgentContactsTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $sam;

    private User $jo;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        Storage::fake('local');
        Notification::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->agency = Agency::factory()->create(['name' => 'Real Estate Geelong']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Geelong', 'slug' => 'geelong']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
        $this->jo = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Jo Agent']);
    }

    /** @param  array<string, mixed>  $extra */
    private function contact(array $extra = []): Contact
    {
        return Contact::query()->create(['agency_id' => $this->agency->id, 'name' => 'Bea Buyer', 'email' => Str::random(6).'@buyer.test', 'mobile' => '+61412'.random_int(100000, 999999), 'kind' => 'buyer', 'source' => 'enquiry', ...$extra]);
    }

    private function listing(?User $agent = null, array $extra = []): Listing
    {
        return Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => ($agent ?? $this->sam)->id, 'suburb_name' => 'Belmont', 'state' => 'VIC', ...$extra]);
    }

    public function test_who_sees_which_contacts(): void
    {
        $shared = $this->contact(['name' => 'Shared Sue']);
        $samPrivate = $this->contact(['name' => 'Sam Private', 'agent_id' => $this->sam->id, 'private' => true]);
        $joPrivate = $this->contact(['name' => 'Jo Private', 'agent_id' => $this->jo->id, 'private' => true]);
        $other = Contact::query()->create(['agency_id' => Agency::factory()->create()->id, 'name' => 'Elsewhere', 'email' => 'x@y.test', 'kind' => 'buyer', 'source' => 'enquiry']);

        $this->actingAs($this->sam)->get('/agent/contacts?scope=team')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agent/contacts')->where('contacts.total', 2));
        $this->actingAs($this->sam)->get("/agent/contacts/{$samPrivate->id}")->assertOk();
        $this->actingAs($this->sam)->get("/agent/contacts/{$shared->id}")->assertOk();
        $this->actingAs($this->sam)->get("/agent/contacts/{$joPrivate->id}")->assertNotFound();
        $this->actingAs($this->sam)->get("/agent/contacts/{$other->id}")->assertNotFound();
        $this->actingAs($this->principal)->get("/agency/contacts/{$joPrivate->id}")->assertOk(); // principals see everyone

        // "Own" sharing: agents see only the people they look after.
        $this->actingAs($this->jo)->put('/agency/contacts-sharing', ['sharing' => 'own'])->assertForbidden();
        $this->actingAs($this->principal)->put('/agency/contacts-sharing', ['sharing' => 'own'])->assertSessionHas('status');
        $this->actingAs($this->sam)->get("/agent/contacts/{$shared->id}")->assertNotFound();
        $this->actingAs($this->sam)->get('/agent/contacts?scope=team')->assertInertia(fn (AssertableInertia $page) => $page->where('filters.scope', 'mine')->where('contacts.total', 1));
    }

    public function test_quick_add_matches_the_same_person_and_records_consent_only_when_confirmed(): void
    {
        $this->actingAs($this->sam)->post('/agent/contacts', ['name' => 'Ned New', 'mobile' => '0412 555 111', 'tags' => ['investor'], 'marketing' => true])
            ->assertSessionHasErrors('confirm_marketing');
        $this->actingAs($this->sam)->post('/agent/contacts', ['name' => 'Ned New', 'mobile' => '0412 555 111', 'tags' => ['investor'], 'marketing' => true, 'confirm_marketing' => true, 'private' => true])
            ->assertRedirect();
        $ned = Contact::query()->where('mobile', '+61412555111')->sole();
        $this->assertSame($this->sam->id, $ned->agent_id);
        $this->assertTrue($ned->private);
        $this->assertSame(['investor'], $ned->tags);
        $this->assertTrue($ned->consents()->where('purpose', 'marketing')->exists());

        // The same mobile again: details are added, no second contact.
        $this->actingAs($this->sam)->post('/agent/contacts', ['mobile' => '+61412555111', 'email' => 'ned@new.test', 'tags' => ['Belmont']])->assertSessionHas('status', 'They were already in your contacts; we added the new details.');
        $this->assertSame(1, Contact::query()->where('mobile', '+61412555111')->count());
        $this->assertSame(['investor', 'Belmont'], $ned->fresh()?->tags);

        // Jo can't see Sam's private contact, even by adding the same person.
        $this->actingAs($this->jo)->post('/agent/contacts', ['mobile' => '0412555111'])->assertSessionHas('status', 'This person is already looked after by Sam Agent. Ask them, or your principal, to share the contact.');

        $this->actingAs($this->sam)->post('/agent/contacts', ['name' => 'Nobody'])->assertSessionHasErrors('mobile');
    }

    public function test_editing_private_and_assigning_agents(): void
    {
        $c = $this->contact(['agent_id' => $this->sam->id]);
        $this->actingAs($this->jo)->patch("/agent/contacts/{$c->id}", ['kind' => 'vendor', 'private' => true, 'tags' => ['vendor']])->assertSessionHas('status');
        $this->assertFalse($c->fresh()?->private); // only Sam can make them private
        $this->assertSame('vendor', $c->fresh()?->kind);

        $this->actingAs($this->principal)->patch("/agency/contacts/{$c->id}", ['kind' => 'vendor', 'agent_id' => $this->jo->id, 'address' => '1 Main St, Belmont VIC', 'phone' => '(03) 5221 1234'])->assertSessionHas('status');
        $this->assertSame($this->jo->id, $c->fresh()?->agent_id);
        $this->assertSame('+61352211234', $c->fresh()?->phone);
        $this->actingAs($this->principal)->patch("/agency/contacts/{$c->id}", ['kind' => 'vendor', 'agent_id' => User::factory()->create()->id])->assertSessionHasErrors('agent_id');
    }

    public function test_the_timeline_shows_every_touch_and_a_call_follows_up_an_open_home(): void
    {
        $c = $this->contact(['agent_id' => $this->sam->id]);
        $c->forceFill(['created_at' => now()->subDays(10)])->save();
        $listing = $this->listing();
        $conversation = DB::table('conversations')->insertGetId(['agency_id' => $this->agency->id, 'contact_id' => $c->id, 'listing_id' => $listing->id, 'status' => 'open', 'reply_token' => Str::random(20), 'subject' => 'About the house', 'created_at' => now()->subDays(2), 'updated_at' => now()]);
        DB::table('messages')->insert(['conversation_id' => $conversation, 'direction' => 'in', 'channel' => 'web', 'body' => 'Is it still for sale?', 'sender_kind' => 'contact', 'created_at' => now()->subDays(2), 'updated_at' => now()]);
        DB::table('inspection_attendances')->insert(['listing_id' => $listing->id, 'contact_id' => $c->id, 'method' => 'qr', 'feedback_token' => Str::random(30), 'checked_in_at' => now()->subDay(), 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->sam)->post("/agent/contacts/{$c->id}/activities", ['kind' => 'call', 'outcome' => 'answered', 'body' => 'Wants a second look on Saturday.'])->assertSessionHas('status');
        $this->actingAs($this->sam)->post("/agent/contacts/{$c->id}/activities", ['kind' => 'note'])->assertSessionHasErrors('body');
        $this->assertNotNull(DB::table('inspection_attendances')->where('contact_id', $c->id)->value('followed_up_at'));

        $this->actingAs($this->sam)->get("/agent/contacts/{$c->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agent/contact')
            ->where('timeline.0.title', 'Call: spoke to them (Sam Agent)')
            ->where('timeline.0.detail', 'Wants a second look on Saturday.')
            ->where('timeline.1.kind', 'inspection')
            ->where('timeline.2.title', 'Website enquiry from them')
            ->where('timeline.2.href', "/agent/inbox/{$conversation}"));
        $this->actingAs($this->principal)->get("/agency/contacts/{$c->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('timeline.0.kind', 'call')->where('timeline.2.href', "/agency/inbox/{$conversation}"));
    }

    public function test_who_to_call_today_ranks_people_with_reasons(): void
    {
        $mine = $this->listing();
        $enquirer = $this->contact(['name' => 'Eve Enquirer']);
        DB::table('conversations')->insert(['agency_id' => $this->agency->id, 'contact_id' => $enquirer->id, 'listing_id' => $mine->id, 'status' => 'open', 'reply_token' => Str::random(20), 'created_at' => now()->subHours(3), 'updated_at' => now()]);
        $visitor = $this->contact(['name' => 'Vic Visitor']);
        DB::table('inspection_attendances')->insert(['listing_id' => $mine->id, 'contact_id' => $visitor->id, 'method' => 'qr', 'feedback_token' => Str::random(30), 'checked_in_at' => now()->subDay(), 'created_at' => now(), 'updated_at' => now()]);
        $appraised = $this->contact(['name' => 'Ann Appraised', 'kind' => 'vendor']);
        DB::table('pipeline_deals')->insert(['agency_id' => $this->agency->id, 'agent_id' => $this->sam->id, 'contact_id' => $appraised->id, 'name' => 'Ann', 'address' => '9 Hill Rd', 'source' => 'manual', 'stage' => 'appraised', 'stage_changed_at' => now()->subDays(120), 'created_at' => now(), 'updated_at' => now()]);
        $neighbour = $this->contact(['name' => 'Nat Neighbour', 'kind' => 'vendor', 'address' => '4 Bay St, Belmont VIC 3216', 'agent_id' => $this->sam->id]);
        $this->listing($this->jo, ['status' => ListingStatus::Sold, 'sold_at' => now()->subDays(3)]);
        $buyer = $this->contact(['name' => 'Bob Bought']);
        DB::table('sales')->insert(['listing_id' => $this->listing($this->jo, ['status' => ListingStatus::Sold, 'sold_at' => now()->subYears(2)])->id, 'state' => 'VIC', 'price_cents' => 1, 'status' => 'settled', 'buyer_contact_id' => $buyer->id, 'settled_at' => now()->subYears(2)->addDays(2), 'created_at' => now(), 'updated_at' => now()]);
        $planned = $this->contact(['name' => 'Pat Planned']);
        DB::table('tasks')->insert(['agency_id' => $this->agency->id, 'user_id' => $this->sam->id, 'title' => 'Call about the unit', 'about_type' => 'contact', 'about_id' => $planned->id, 'due_at' => now(), 'repeat' => 'none', 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        $optedOut = $this->contact(['name' => 'Olly Out', 'kind' => 'vendor', 'address' => '7 Sea St, Belmont', 'opted_out_at' => now()]);

        $list = app(CallList::class)->for($this->sam, $this->agency);
        $names = array_map(fn ($p) => $p['contact']['name'], $list);
        $this->assertSame('Eve Enquirer', $names[0]);
        $this->assertSame('Pat Planned', $names[1]);
        $this->assertSame('Vic Visitor', $names[2]);
        $this->assertContains('Ann Appraised', $names);
        $this->assertContains('Nat Neighbour', $names);
        $this->assertContains('Bob Bought', $names);
        $this->assertNotContains('Olly Out', $names); // opted out, and didn't write first
        $this->assertStringContainsString('hasn’t had a reply', $list[0]['reasons'][0]);
        $this->assertStringContainsString('days ago, not listed yet', collect($list)->firstWhere('contact.name', 'Ann Appraised')['reasons'][0]);
        $this->assertStringContainsString('A home in Belmont sold', collect($list)->firstWhere('contact.name', 'Nat Neighbour')['reasons'][0]);
        $this->assertSame('Bought 2 years ago this week', collect($list)->firstWhere('contact.name', 'Bob Bought')['reasons'][0]);

        // Logged a call: off the list for three days.
        $this->actingAs($this->sam)->post("/agent/contacts/{$visitor->id}/activities", ['kind' => 'call', 'outcome' => 'no_answer']);
        $this->assertNotContains('Vic Visitor', array_map(fn ($p) => $p['contact']['name'], app(CallList::class)->for($this->sam, $this->agency)));
        // Jo has none of Sam's signals.
        $this->assertSame([], array_map(fn ($p) => $p['contact']['name'], array_filter(app(CallList::class)->for($this->jo, $this->agency), fn ($p) => $p['contact']['name'] === 'Eve Enquirer')));

        $this->actingAs($this->sam)->get('/agent/call-list')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('areas/agent/call-list')->where('people.0.contact.name', 'Eve Enquirer'));
        $this->actingAs($this->sam)->get('/agent')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('myDay.call_list.0.contact.name', 'Eve Enquirer'));
    }

    public function test_a_business_card_is_read_by_the_ai(): void
    {
        $fake = new FakeAiClient(['{"name":"Lee Lister","email":"LEE@Lister.com.au","mobile":"0412 000 111","phone":"03 5221 0000","company":"Lister Homes","title":"Director","address":"2 Main St, Geelong"}']);
        $this->app->instance(AiClient::class, $fake);
        $card = UploadedFile::fake()->image('card.jpg', 800, 500);

        $this->actingAs($this->sam)->post('/agent/contacts/card', ['card' => $card], ['Accept' => 'application/json'])->assertOk()
            ->assertJson(['name' => 'Lee Lister', 'email' => 'lee@lister.com.au', 'mobile' => '+61412000111', 'phone' => '+61352210000', 'company' => 'Lister Homes']);
        $this->assertSame('image', $fake->calls[0]['content'][0]['type'] ?? null);
        $this->assertSame(0, Contact::query()->count()); // nothing saved until the agent checks it
    }

    public function test_phone_contacts_import_as_the_agents_own(): void
    {
        $vcf = "BEGIN:VCARD\r\nVERSION:3.0\r\nFN:Mia Mobile\r\nTEL;TYPE=CELL:0412 777 888\r\nTEL;TYPE=HOME:(03) 5222 3333\r\nEMAIL:mia@example.test\r\nCATEGORIES:Buyers,Belmont\r\nEND:VCARD\r\n"
            ."BEGIN:VCARD\r\nVERSION:3.0\r\nN:Lane;Lou;;;\r\nitem1.TEL:0499 111 222\r\nEND:VCARD\r\nBEGIN:VCARD\r\nFN:No Way\r\nEND:VCARD\r\n";
        $this->actingAs($this->sam)->post('/agent/contacts/import', ['file' => UploadedFile::fake()->createWithContent('contacts.vcf', $vcf)])->assertSessionHasNoErrors();
        $this->actingAs($this->sam)->get('/agent/contacts')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('import.counts.new', 2)->where('import.counts.skip', 1));
        $import = ContactImport::query()->sole();
        $this->actingAs($this->jo)->post("/agent/contacts/import/{$import->id}/run")->assertNotFound(); // Sam's own import
        $this->actingAs($this->sam)->post("/agent/contacts/import/{$import->id}/run")->assertSessionHas('status');

        $mia = Contact::query()->where('email', 'mia@example.test')->sole();
        $this->assertSame($this->sam->id, $mia->agent_id);
        $this->assertSame('+61412777888', $mia->mobile);
        $this->assertSame('+61352223333', $mia->phone);
        $this->assertSame(['Buyers', 'Belmont'], $mia->tags);
        $this->assertSame('Lou Lane', Contact::query()->where('mobile', '+61499111222')->value('name'));
        $this->assertFalse($mia->consents()->exists()); // phone contacts haven't agreed to marketing
    }

    public function test_logged_touches_need_a_kind_and_known_outcome(): void
    {
        $c = $this->contact();
        $this->actingAs($this->sam)->post("/agent/contacts/{$c->id}/activities", ['kind' => 'fax'])->assertSessionHasErrors('kind');
        $this->actingAs($this->sam)->post("/agent/contacts/{$c->id}/activities", ['kind' => 'call', 'outcome' => 'maybe'])->assertSessionHasErrors('outcome');
        $this->actingAs($this->principal)->post("/agency/contacts/{$c->id}/activities", ['kind' => 'meeting', 'outcome' => 'booked'])->assertSessionHas('status');
        $this->assertSame('booked', ContactActivity::query()->sole()->outcome);
    }
}
