<?php

namespace Tests\Feature\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyInvitation;
use App\Domain\Agency\Move\AgencyMove;
use App\Domain\Agency\Move\AgencyMoves;
use App\Domain\Agency\Move\Notifications\MoveNotice;
use App\Domain\Agency\Onboarding\TeamInvitations;
use App\Domain\Compliance\Models\ComplianceItem;
use App\Domain\Contact\Import\ContactImport;
use App\Domain\Contact\Models\Contact;
use App\Domain\Crm\Models\CrmConnection;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Import\ListingImport;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Http\SafeUrl;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 34.1: moving an agency from MRI (or any CRM) to Soldly. */
class MoveToSoldlyTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test']);
        Storage::fake('local');
        Storage::fake(config('filesystems.media_disk', 'public'));
        Notification::fake();
        $this->withoutMiddleware(ThrottleRequests::class); // many uploads and runs from one person in a few seconds
        Http::fake(['*' => Http::response('', 404)]); // photos are copied in the background; not needed here
        $this->app->instance(SafeUrl::class, new SafeUrl(fn (string $host): array => ['93.184.216.34']));
        $this->agency = Agency::factory()->create(['name' => 'Real Estate Geelong']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Geelong', 'slug' => 'geelong']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent', 'email' => 'sam@reg.com.au']);
    }

    private function xml(): string
    {
        $text = 'Three bedrooms close to the waterfront, with a large north-facing deck, a renovated kitchen and a double garage. Walk to schools, shops and the bay.';

        return <<<XML
<?xml version="1.0" encoding="utf-8"?>
<propertyList date="2026-12-13-10:00:00" username="REG01">
  <residential status="current">
    <uniqueID>MRI-1</uniqueID>
    <listingAgent id="1"><name>Sam Agent</name><email>sam@reg.com.au</email></listingAgent>
    <priceView>\$850,000 - \$900,000</priceView><price display="yes">850000</price>
    <address display="yes"><streetNumber>12</streetNumber><street>Bay St</street><suburb>Geelong</suburb><state>VIC</state><postcode>3220</postcode></address>
    <category name="House"/><headline>Waterfront family home</headline><description>{$text}</description>
    <features><bedrooms>3</bedrooms><bathrooms>2</bathrooms><garages>2</garages></features>
  </residential>
  <residential status="current">
    <uniqueID>MRI-2</uniqueID>
    <underOffer value="yes"/>
    <listingAgent id="1"><name>Jo New</name><email>jo@reg.com.au</email></listingAgent>
    <price display="yes">700000</price>
    <address display="yes"><streetNumber>3</streetNumber><street>Hill Rd</street><suburb>Belmont</suburb><state>VIC</state><postcode>3216</postcode></address>
    <category name="Unit"/><headline>Easy living</headline><description>{$text}</description>
    <features><bedrooms>2</bedrooms><bathrooms>1</bathrooms></features>
  </residential>
  <residential status="sold">
    <uniqueID>MRI-3</uniqueID>
    <listingAgent id="1"><name>Jo New</name><email>jo@reg.com.au</email></listingAgent>
    <address display="yes"><streetNumber>8</streetNumber><street>Sea Pde</street><suburb>Geelong</suburb><state>VIC</state><postcode>3220</postcode></address>
    <category name="House"/><headline>Sold</headline><description>{$text}</description>
    <soldDetails><price display="yes">1210000</price><date>2026-10-02</date></soldDetails>
  </residential>
  <residential status="current">
    <uniqueID>MRI-5</uniqueID>
    <listingAgent id="1"><name>Sam Agent</name><email>sam@reg.com.au</email></listingAgent>
    <price display="yes">1500000</price>
    <address display="yes"><streetNumber>5</streetNumber><street>Ocean St</street><suburb>Bondi</suburb><state>NSW</state><postcode>2026</postcode></address>
    <category name="House"/><headline>Beach house</headline><description>{$text}</description>
    <features><bedrooms>4</bedrooms><bathrooms>2</bathrooms></features>
  </residential>
  <residential status="withdrawn"><uniqueID>MRI-4</uniqueID><address><suburb>Geelong</suburb><state>VIC</state><postcode>3220</postcode></address></residential>
</propertyList>
XML;
    }

    private function import(array $agents = []): ListingImport
    {
        $this->actingAs($this->principal)->post('/agency/import', ['file' => UploadedFile::fake()->createWithContent('mri.xml', $this->xml())])->assertSessionHasNoErrors();
        $import = ListingImport::query()->latest('id')->firstOrFail();
        $this->actingAs($this->principal)->post("/agency/import/{$import->id}/run", ['agents' => $agents])->assertSessionHas('status');

        return $import->fresh() ?? $import;
    }

    public function test_sold_listings_come_in_as_silent_history_and_can_be_undone(): void
    {
        $this->actingAs($this->principal)->post('/agency/import', ['file' => UploadedFile::fake()->createWithContent('mri.xml', $this->xml())]);
        $preview = ListingImport::query()->latest('id')->firstOrFail()->preview;
        $this->assertSame(['new' => 3, 'update' => 0, 'history' => 1, 'skip' => 1], $preview['counts']);

        $import = $this->import();
        $sold = Listing::acrossAgencies()->where('reaxml_unique_id', 'MRI-3')->firstOrFail();
        $this->assertSame(ListingStatus::Sold, $sold->status);
        $this->assertSame(1210000, $sold->sold_price);
        $this->assertTrue($sold->sold_price_disclosed);
        $this->assertSame('2026-10-02', $sold->sold_at?->setTimezone('Australia/Sydney')->toDateString());
        $this->assertTrue($sold->isImportedHistory());
        $this->assertFalse(ListingPortalState::query()->where('listing_id', $sold->id)->exists());
        $this->assertSame(1, $import->summary['history']);
        $this->assertSame(3, $import->summary['created']);

        $this->actingAs($this->principal)->post("/agency/import/{$import->id}/undo")->assertSessionHas('status');
        $this->assertFalse(Listing::acrossAgencies()->where('reaxml_unique_id', 'MRI-3')->exists());
        $this->assertFalse(Listing::acrossAgencies()->where('reaxml_unique_id', 'MRI-1')->exists());

        // Importing the same file twice updates rather than duplicates.
        $this->import();
        $this->import();
        $this->assertSame(1, Listing::acrossAgencies()->where('reaxml_unique_id', 'MRI-3')->count());
    }

    public function test_history_can_be_left_out(): void
    {
        $this->actingAs($this->principal)->post('/agency/import', ['file' => UploadedFile::fake()->createWithContent('mri.xml', $this->xml()), 'with_history' => false]);
        $this->assertSame(0, ListingImport::query()->latest('id')->firstOrFail()->preview['counts']['history']);
    }

    public function test_agents_not_on_the_team_are_invited_and_get_their_listings_when_they_join(): void
    {
        $this->import(['jo@reg.com.au' => 'invite']);
        $invitation = AgencyInvitation::query()->where('email', 'jo@reg.com.au')->firstOrFail();
        $this->assertSame($this->agent->id, Listing::acrossAgencies()->where('reaxml_unique_id', 'MRI-1')->value('lead_agent_id'));
        $this->assertNull(Listing::acrossAgencies()->where('reaxml_unique_id', 'MRI-2')->value('lead_agent_id'));

        $jo = User::factory()->create(['email' => 'jo@reg.com.au']);
        app(TeamInvitations::class)->accept($invitation, $jo);
        $this->assertSame($jo->id, Listing::acrossAgencies()->where('reaxml_unique_id', 'MRI-2')->value('lead_agent_id'));
        $this->assertSame($jo->id, Listing::acrossAgencies()->where('reaxml_unique_id', 'MRI-3')->value('lead_agent_id'));
    }

    public function test_a_crm_contact_export_keeps_phone_address_tags_agent_and_date(): void
    {
        $csv = "First Name,Last Name,Email,Mobile,Home Phone,Postal Address,Categories,Contact Owner,Date Created,Marketing\n"
            ."Bea,Buyer,bea@buyer.test,0412 345 678,(03) 5221 1234,\"1 Main St, Geelong VIC 3220\",\"Buyer; Investor\",Sam Agent,13/02/2019,Yes\n";
        $this->actingAs($this->principal)->post('/agency/contact-imports', ['file' => UploadedFile::fake()->createWithContent('vault.csv', $csv)])->assertSessionHasNoErrors();
        $import = ContactImport::query()->latest('id')->firstOrFail();
        $this->assertSame('Contact Owner', $import->columns['agent']);
        $this->actingAs($this->principal)->post("/agency/contact-imports/{$import->id}/run");

        $bea = Contact::query()->where('email', 'bea@buyer.test')->firstOrFail();
        $this->assertSame($this->agent->id, $bea->agent_id);
        $this->assertSame('+61352211234', $bea->phone);
        $this->assertSame('1 Main St, Geelong VIC 3220', $bea->address);
        $this->assertSame(['Buyer', 'Investor'], $bea->tags);
        $this->assertSame('2019-02-13', $bea->first_contact_at?->setTimezone('Australia/Sydney')->toDateString());
    }

    public function test_go_live_together_keeps_unique_ids_and_under_offer_and_holds_what_fails(): void
    {
        $this->actingAs($this->principal)->put('/agency/move', ['source' => 'vaultre', 'ends_on' => now()->addDays(6)->toDateString()])->assertSessionHasNoErrors();
        $this->import();
        // One listing loses its description: held with the reason.
        Listing::acrossAgencies()->where('reaxml_unique_id', 'MRI-2')->update(['description' => null]);

        $this->actingAs($this->agent)->post('/agency/move/go-live')->assertForbidden();
        $this->actingAs($this->principal)->post('/agency/move/go-live')->assertSessionHas('status');
        // NSW needs the contract of sale before advertising: held until the principal records the agency holds it.
        $nsw = Listing::acrossAgencies()->where('reaxml_unique_id', 'MRI-5')->firstOrFail();
        $this->assertSame(ListingStatus::Draft, $nsw->status);
        $this->assertStringContainsString('already holds these', implode(' ', collect(AgencyMove::query()->firstOrFail()->go_live_report['held'])->firstWhere('id', $nsw->id)['reasons']));
        $r = $this->actingAs($this->principal)->post('/agency/move/go-live', ['documents_note' => 'Contracts are held at the office for every listing.']);
        $r->assertSessionHas('status');
        $this->assertSame(ListingStatus::Active, $nsw->fresh()?->status);

        $one = Listing::acrossAgencies()->where('reaxml_unique_id', 'MRI-1')->firstOrFail();
        $this->assertSame(ListingStatus::Active, $one->status);
        $this->assertNull($one->seller_package_id);
        $this->assertSame('MRI-1', $one->reaxml_unique_id); // the portals update the same ad
        $this->assertNotNull($one->listed_at);
        $two = Listing::acrossAgencies()->where('reaxml_unique_id', 'MRI-2')->firstOrFail();
        $this->assertSame(ListingStatus::Draft, $two->status);
        $report = AgencyMove::query()->firstOrFail()->go_live_report;
        $this->assertSame(1, $report['live']); // the NSW one, on the second press
        $this->assertSame($two->id, $report['held'][0]['id']);
        $this->assertSame(['Required details: Missing: description'], $report['held'][0]['reasons']);
        $this->assertStringContainsString('Photos', $report['advice'][0]['notes'][0]); // advice only
        $this->assertNotNull(ComplianceItem::query()->where('listing_id', $nsw->id)->whereNotNull('overridden_at')->first());

        // Fixed, and pressed again: it goes live under offer, as it was.
        $two->forceFill(['description' => str_repeat('A lovely unit near the water. ', 6)])->save();
        $this->actingAs($this->principal)->post('/agency/move/go-live');
        $this->assertSame(ListingStatus::UnderOffer, $two->fresh()?->status);
        $this->assertSame(ListingStatus::Sold, Listing::acrossAgencies()->where('reaxml_unique_id', 'MRI-3')->value('status'));
    }

    public function test_the_move_page_checklist_old_crm_and_finish(): void
    {
        $this->actingAs($this->principal)->get('/agency/move')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('areas/agency/move')->where('move', null)->where('progress.done', 0));
        $this->actingAs($this->principal)->put('/agency/move', ['source' => 'other', 'source_name' => 'Old CRM', 'ends_on' => now()->subDay()->toDateString()])->assertSessionHasErrors('ends_on');
        $this->actingAs($this->principal)->put('/agency/move', ['source' => 'vaultre', 'ends_on' => now('Australia/Sydney')->addDays(2)->toDateString()])->assertSessionHasNoErrors();
        $connection = CrmConnection::query()->create(['agency_id' => $this->agency->id, 'crm' => 'vaultre', 'status' => 'active', 'credentials' => ['token' => 'x']]);

        $this->actingAs($this->principal)->get('/agency/move')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('move.label', 'MRI Vault CRM (VaultRE)')
            ->where('progress.crm.sending', true)
            ->where('request_email.subject', 'Real Estate Geelong: full data export'));

        $this->actingAs($this->principal)->post('/agency/move/stop-sending')->assertSessionHas('status');
        $this->assertSame('from_crm', $connection->fresh()?->direction('contact'));
        $this->assertSame('off', $connection->fresh()?->direction('activity'));
        $this->actingAs($this->principal)->post('/agency/move/disconnect');
        $this->assertSame('disconnected', $connection->fresh()?->status);

        foreach (array_keys(AgencyMoves::CHECKLIST) as $item) {
            $this->actingAs($this->principal)->put('/agency/move/checklist', ['item' => $item, 'done' => true])->assertSessionHasNoErrors();
        }
        $this->assertTrue(app(AgencyMoves::class)->progress($this->agency, AgencyMove::query()->first())['steps']['switch']);
        $this->actingAs($this->principal)->put('/agency/move/checklist', ['item' => 'cancelled', 'done' => false]);
        $this->assertArrayNotHasKey('cancelled', AgencyMove::query()->firstOrFail()->checklist ?? []);

        $this->actingAs($this->principal)->post('/agency/move/finish')->assertSessionHas('status');
        $this->assertSame('done', AgencyMove::query()->firstOrFail()->status);
    }

    public function test_admins_see_every_move_and_principals_are_reminded_before_the_end_date(): void
    {
        app(AgencyMoves::class)->save($this->agency, 'vaultre', null, now('Australia/Sydney')->addDays(2)->toDateString(), $this->principal);
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();

        $this->actingAs($admin)->get('/admin/moves')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/moves')->where('moves.0.agency.name', 'Real Estate Geelong')->where('moves.0.days_left', 2));
        $this->actingAs($this->principal)->get('/admin/moves')->assertForbidden();

        $this->assertSame(1, app(AgencyMoves::class)->remind());
        Notification::assertSentTo($this->principal, MoveNotice::class);
        $this->assertSame(0, app(AgencyMoves::class)->remind()); // once
    }
}
