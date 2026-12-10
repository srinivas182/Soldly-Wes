<?php

namespace Tests\Feature\Crm;

use App\Domain\Agency\Models\Agency;
use App\Domain\Contact\Models\Contact;
use App\Domain\Crm\Connectors\AgentBoxConnector;
use App\Domain\Crm\Connectors\CrmConnectors;
use App\Domain\Crm\Connectors\CrmRejected;
use App\Domain\Crm\Connectors\CrmUnavailable;
use App\Domain\Crm\Connectors\RexConnector;
use App\Domain\Crm\Models\CrmConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Sprint 14.2: Rex and AgentBox (Reapit Sales), from recorded examples of their formats. */
class RexAgentBoxConnectorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['crm.rex.url' => 'https://rex.test/v1/rex', 'crm.rex.enabled' => true, 'crm.agentbox.url' => 'https://agentbox.test', 'crm.agentbox.enabled' => true]);
        Http::preventStrayRequests();
    }

    private function connection(string $crm, array $credentials): CrmConnection
    {
        return CrmConnection::query()->create(['agency_id' => Agency::factory()->create()->id, 'crm' => $crm, 'status' => 'active', 'credentials' => $credentials]);
    }

    public function test_both_are_registered_and_wait_for_soldlys_access(): void
    {
        $this->assertInstanceOf(RexConnector::class, app(CrmConnectors::class)->for('rex'));
        $this->assertInstanceOf(AgentBoxConnector::class, app(CrmConnectors::class)->for('agentbox'));
        config(['crm.rex.enabled' => false, 'crm.agentbox.enabled' => false]);
        $this->assertFalse((new RexConnector)->available());
        $this->assertFalse((new AgentBoxConnector)->available());
        $this->assertSame(3600, (new RexConnector)->hourlyLimit());
        $this->assertStringContainsString('API Key, Client ID and Office ID', (string) (new AgentBoxConnector)->guide());
    }

    public function test_rex_signs_in_reads_contacts_and_listings_and_signs_in_again_when_the_token_expires(): void
    {
        $c = $this->connection('rex', ['email' => 'soldly@harbour.test', 'password' => 'pw']);
        $searches = 0;
        Http::fake([
            'rex.test/v1/rex/authentication/login' => Http::sequence()->push(['result' => 'tok-1', 'error' => null])->push(['result' => 'tok-2', 'error' => null]),
            'rex.test/v1/rex/user-profile/get-all-accounts' => Http::response(['result' => [['account_id' => 55, 'name' => 'Harbour Realty']], 'error' => null]),
            'rex.test/v1/rex/webhooks/create' => Http::response(['result' => 1, 'error' => null]),
            'rex.test/v1/rex/contacts/search' => function () use (&$searches) {
                $searches++;

                return $searches === 1
                    ? Http::response(['result' => null, 'error' => ['type' => 'AuthenticationException', 'message' => 'Token expired']], 401)
                    : Http::response(['result' => ['rows' => [[
                        '_id' => 31, 'name' => 'Bea Lee', 'type' => 'person', 'system_modtime' => 1797000000, 'agent_id' => 4, 'marketing_unsubscribed' => true,
                        'related' => ['contact_emails' => [['email_address' => 'Bea@Buyer.test']], 'contact_phones' => [['phone_number' => '02 9000 0000', 'phone_type' => 'home'], ['phone_number' => '0412 000 111', 'phone_type' => 'mobile']]],
                    ]], 'total' => 250], 'error' => null]);
            },
            'rex.test/v1/rex/listings/search' => Http::response(['result' => ['rows' => [[
                '_id' => 71, 'system_listing_state' => 'under_contract', 'property_category' => 'Townhouse', 'price_match' => 950000, 'attr_bedrooms' => 3, 'listing_agent_1_id' => 4,
                'property' => ['address' => ['street_number' => '4', 'street_name' => 'Ocean Rd', 'suburb_or_town' => 'Manly', 'state_or_region' => 'nsw', 'postcode' => '2095']],
                'advert_internet' => ['heading' => 'Bright townhouse', 'body' => 'Two levels.'],
            ]], 'total' => 1], 'error' => null]),
        ]);
        $rex = new RexConnector;
        $check = $rex->check($c);
        $this->assertSame(['Harbour Realty', '55'], [$check['account'], $check['id']]);
        $this->assertNotNull($c->webhook_secret);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'webhooks/create') && str_contains((string) $r['data']['url'], "/crm/webhooks/rex/{$c->uuid}?key="));

        $page = $rex->changes($c, 'contact', '2026-12-09T00:00:00+00:00', 1);
        $this->assertTrue($page['more']);
        $this->assertSame(['31', ['name' => 'Bea Lee', 'email' => 'bea@buyer.test', 'mobile' => '+61412000111', 'kind' => 'buyer', 'opted_out' => true, 'owner' => '4']], [$page['records'][0]->remoteId, $page['records'][0]->values]);
        $this->assertSame('tok-2', $c->fresh()?->credential('token')); // signed in again after the expired token
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'contacts/search') && $r['criteria'][0]['name'] === 'system_modtime' && $r['limit'] === 100);

        $listing = $rex->changes($c, 'listing', null, 1)['records'][0]->values;
        $this->assertSame(['under_offer', 'townhouse', 'Ocean Rd', 'NSW', 950000, 'Bright townhouse', '4'], [$listing['status'], $listing['property_type'], $listing['street_name'], $listing['state'], $listing['price_min'], $listing['headline'], $listing['owner']]);
    }

    public function test_rex_writes_and_explains_refusals(): void
    {
        $c = $this->connection('rex', ['email' => 'soldly@harbour.test', 'password' => 'pw', 'token' => 'tok']);
        Http::fake([
            'rex.test/v1/rex/contacts/create' => Http::response(['result' => 812, 'error' => null]),
            'rex.test/v1/rex/contacts/update' => Http::response(['result' => null, 'error' => ['type' => 'ValidationException', 'message' => 'Phone number is invalid']]),
            'rex.test/v1/rex/notes/create' => Http::response(['result' => 9, 'error' => null]),
        ]);
        $rex = new RexConnector;
        $this->assertSame('812', $rex->save($c, 'contact', null, ['name' => 'Bea Lee', 'email' => 'bea@buyer.test', 'mobile' => '+61412000111', 'opted_out' => false, 'owner' => '4']));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'contacts/create') && $r['data']['related']['contact_emails'][0]['email_address'] === 'bea@buyer.test' && $r['data']['marketing_unsubscribed'] === false && $r->hasHeader('Authorization', 'Bearer tok'));
        $rex->save($c, 'note', null, ['about_type' => 'deal', 'about' => '77', 'body' => 'Called the vendor.']);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'notes/create') && $r['data']['related'] === ['appraisal_id' => '77']);

        $this->expectException(CrmRejected::class);
        $this->expectExceptionMessage('Rex refused it: Phone number is invalid');
        $rex->save($c, 'contact', '812', ['mobile' => '+61']);
    }

    public function test_rex_webhooks_carry_a_private_key_and_name_the_changed_record(): void
    {
        $c = $this->connection('rex', ['email' => 'e', 'password' => 'p', 'token' => 'tok']);
        $c->forceFill(['webhook_secret' => 'secret-key'])->save();
        app(CrmConnectors::class)->fake('rex', new RexConnector);
        Http::fake(['rex.test/v1/rex/contacts/read' => Http::response(['result' => ['_id' => 31, 'name' => 'Bea Lee', 'related' => ['contact_emails' => [['email_address' => 'bea@buyer.test']]]], 'error' => null])]);

        $this->postJson("/crm/webhooks/rex/{$c->uuid}?key=wrong", ['service' => 'contacts', 'event' => 'contacts.update', 'record_id' => 31])->assertStatus(401);
        $this->postJson("/crm/webhooks/rex/{$c->uuid}?key=secret-key", ['service' => 'contacts', 'event' => 'contacts.update', 'record_id' => 31])->assertOk()->assertJson(['records' => 1]);
        $this->assertSame('Bea Lee', Contact::query()->where('email', 'bea@buyer.test')->value('name'));
    }

    public function test_agentbox_uses_each_offices_details_and_reads_changes_since_the_last_check(): void
    {
        $c = $this->connection('agentbox', ['client_id' => 'cid', 'api_key' => 'key', 'office_id' => '12']);
        Http::fake([
            'agentbox.test/offices/12*' => Http::response(['response' => ['office' => ['id' => 12, 'name' => 'Harbour Realty Manly']]]),
            'agentbox.test/staff*' => Http::response(['response' => ['staffMembers' => [['id' => 'S1', 'firstName' => 'Amy', 'lastName' => 'Agent', 'email' => 'Amy@Harbour.test']]]]),
            'agentbox.test/contacts?*' => Http::response(['response' => ['contacts' => [[
                'id' => 'C9', 'firstName' => 'Fay', 'lastName' => 'Kim', 'email' => 'Fay@Buyer.test', 'mobile' => '0412 000 444', 'contactClasses' => ['Vendor'], 'unsubscribed' => false,
                'ownerStaffMember' => ['id' => 'S1'], 'lastModified' => '2026-12-10 09:00:00',
            ]], 'current' => 1, 'last' => 3, 'items' => 250]]),
            'agentbox.test/notes*' => Http::response(['response' => ['note' => ['id' => 'N1']]]),
            'agentbox.test/listings*' => Http::response(null, 429),
        ]);
        $box = new AgentBoxConnector;
        $this->assertSame(['Harbour Realty Manly', '12'], [$box->check($c)['account'], $box->check($c)['id']]);
        $this->assertSame([['id' => 'S1', 'name' => 'Amy Agent', 'email' => 'amy@harbour.test']], $box->users($c));
        $page = $box->changes($c, 'contact', '2026-12-09T22:00:00+00:00', 1);
        $this->assertSame([true, 'vendor', '+61412000444', 'S1'], [$page['more'], $page['records'][0]->values['kind'], $page['records'][0]->values['mobile'], $page['records'][0]->values['owner']]);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'contacts?') && str_contains(urldecode($r->url()), 'filter[modifiedAfter]=2026-12-10 09:00:00')
            && str_contains(urldecode($r->url()), 'filter[officeId]=12') && str_contains($r->url(), 'version=2') && $r->hasHeader('X-Client-ID', 'cid') && $r->hasHeader('X-API-Key', 'key'));
        $this->assertSame(250, $box->count($c, 'contact'));
        $this->assertSame('N1', $box->save($c, 'note', null, ['about_type' => 'contact', 'about' => 'C9', 'body' => 'Enquiry about 12 Harbour St']));
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['note']['attachedContact'] === ['id' => 'C9']);
        $this->assertFalse($box->pushesChanges());

        $this->expectException(CrmUnavailable::class);
        $box->changes($c, 'listing', null, 1);
    }
}
