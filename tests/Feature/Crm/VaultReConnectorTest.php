<?php

namespace Tests\Feature\Crm;

use App\Domain\Agency\Models\Agency;
use App\Domain\Contact\Models\Contact;
use App\Domain\Crm\Connectors\CrmRejected;
use App\Domain\Crm\Connectors\CrmUnavailable;
use App\Domain\Crm\Connectors\VaultReConnector;
use App\Domain\Crm\Models\CrmConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** Sprint 14.1: VaultRE's API and webhooks, from recorded examples of its documented formats. */
class VaultReConnectorTest extends TestCase
{
    use RefreshDatabase;

    private CrmConnection $c;

    private VaultReConnector $vault;

    protected function setUp(): void
    {
        parent::setUp();
        config(['crm.vaultre.api_key' => 'soldly-key', 'crm.vaultre.url' => 'https://vault.test/api/v1.3', 'crm.vaultre.daily_limit' => 10000]);
        Http::preventStrayRequests();
        RateLimiter::clear('crm:vaultre:daily');
        $this->c = CrmConnection::query()->create(['agency_id' => Agency::factory()->create()->id, 'crm' => 'vaultre', 'status' => 'active', 'credentials' => ['token' => 'agency-token'], 'remote_account_id' => '77']);
        $this->vault = new VaultReConnector;
    }

    public function test_it_checks_the_token_and_names_missing_permissions(): void
    {
        Http::fake([
            'vault.test/api/v1.3/account' => Http::response(['id' => 77, 'name' => 'Harbour Realty']),
            'vault.test/api/v1.3/scopes' => Http::response(['items' => ['contacts_read', 'contacts_write']]),
        ]);
        $this->assertSame(['account' => 'Harbour Realty', 'id' => '77', 'scopes' => ['contacts_read', 'contacts_write'], 'missing' => ['properties']], $this->vault->check($this->c));
        Http::assertSent(fn (Request $r) => $r->hasHeader('X-Api-Key', 'soldly-key') && $r->hasHeader('Authorization', 'Bearer agency-token'));
        $this->assertTrue($this->vault->available());
    }

    public function test_contacts_and_listings_are_read_in_soldly_terms(): void
    {
        Http::fake([
            'vault.test/api/v1.3/contacts*' => Http::response(['items' => [[
                'id' => 501, 'firstName' => 'Bea', 'lastName' => 'Lee', 'emails' => ['Bea@Buyer.test'], 'phoneNumbers' => [['number' => '02 9000 0000', 'typeCode' => 'H'], ['number' => '0412 000 111', 'typeCode' => 'M']],
                'categories' => [['name' => 'Vendor']], 'doNotContact' => true, 'contactStaff' => [['id' => 9]], 'modified' => '2026-12-09T22:00:00+00:00',
            ]], 'totalItems' => 120, 'totalPages' => 2]),
            'vault.test/api/v1.3/properties/residential/sale*' => Http::response(['items' => [[
                'id' => 801, 'address' => ['unitNumber' => '3', 'streetNumber' => '12', 'street' => 'Harbour St', 'suburb' => ['name' => 'Manly', 'postcode' => '2095', 'state' => ['abbreviation' => 'nsw']]],
                'heading' => 'Sunny', 'description' => 'Close to the beach.', 'searchPrice' => 1500000, 'displayPrice' => 'Offers over $1.5m', 'bed' => 3, 'bath' => 2, 'garages' => 1, 'carports' => 1,
                'landArea' => ['value' => 450], 'status' => ['name' => 'Conditional'], 'type' => ['name' => 'Townhouse'], 'contactStaff' => [['id' => 9]],
            ]], 'totalPages' => 1]),
        ]);
        $page = $this->vault->changes($this->c, 'contact', '2026-12-09T00:00:00+00:00', 1);
        $this->assertTrue($page['more']);
        $bea = $page['records'][0];
        $this->assertSame(['501', ['name' => 'Bea Lee', 'email' => 'bea@buyer.test', 'mobile' => '+61412000111', 'kind' => 'vendor', 'opted_out' => true, 'owner' => '9']], [$bea->remoteId, $bea->values]);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'modifiedSince=2026-12-09') && str_contains($r->url(), 'pagesize=100'));

        $listing = $this->vault->changes($this->c, 'listing', null, 1)['records'][0];
        $this->assertSame(['3', '12', 'Harbour St', 'Manly', 'NSW', '2095', 1500000, 2, 'under_offer', 'townhouse'], [
            $listing->values['unit_number'], $listing->values['street_number'], $listing->values['street_name'], $listing->values['suburb_name'], $listing->values['state'],
            $listing->values['postcode'], $listing->values['price_min'], $listing->values['car_spaces'], $listing->values['status'], $listing->values['property_type'],
        ]);
        $this->assertSame([], $this->vault->changes($this->c, 'deal', null, 1)['records']);
    }

    public function test_it_writes_contacts_and_notes_in_vaultre_terms(): void
    {
        Http::fake([
            'vault.test/api/v1.3/contacts' => Http::response(['id' => 900], 201),
            'vault.test/api/v1.3/contacts/900' => Http::response(['id' => 900]),
            'vault.test/api/v1.3/contacts/900/notes' => Http::response(['id' => 1]),
        ]);
        $this->assertSame('900', $this->vault->save($this->c, 'contact', null, ['name' => 'Mary Jane Lee', 'email' => 'mj@buyer.test', 'mobile' => '+61412000111', 'opted_out' => false, 'owner' => '9']));
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['firstName'] === 'Mary Jane' && $r['lastName'] === 'Lee' && $r['emails'] === ['mj@buyer.test']
            && $r['phoneNumbers'] === [['number' => '+61412000111', 'typeCode' => 'M']] && $r['doNotContact'] === false && $r['contactStaff'] === [['id' => 9]]);

        $this->vault->save($this->c, 'contact', '900', ['opted_out' => true]);
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->data() === ['doNotContact' => true]); // only what changed
        $this->vault->save($this->c, 'note', null, ['about_type' => 'contact', 'about' => '900', 'body' => 'Enquiry about 12 Harbour St']);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/contacts/900/notes') && $r['note'] === 'Enquiry about 12 Harbour St');
    }

    public function test_errors_are_explained_and_the_shared_daily_allowance_is_kept(): void
    {
        Http::fake(['vault.test/*' => Http::sequence()->push(null, 401)->push(['message' => 'Email is invalid'], 400)->push(null, 429)->push(null, 503)]);
        foreach ([
            [CrmRejected::class, 'didn’t accept the access token'],
            [CrmRejected::class, 'VaultRE refused it: Email is invalid'],
            [CrmUnavailable::class, 'busy'],
            [CrmUnavailable::class, 'busy'],
        ] as [$class, $text]) {
            try {
                $this->vault->save($this->c, 'contact', '1', ['email' => 'x']);
                $this->fail('Expected '.$class);
            } catch (CrmRejected|CrmUnavailable $e) {
                $this->assertInstanceOf($class, $e);
                $this->assertStringContainsString($text, $e->getMessage());
            }
        }

        config(['crm.vaultre.daily_limit' => 4]);
        $this->expectException(CrmUnavailable::class);
        $this->expectExceptionMessage('today’s VaultRE allowance');
        $this->vault->count($this->c, 'contact');
    }

    public function test_webhooks_are_checked_with_the_signature_and_read(): void
    {
        $this->c->forceFill(['status' => 'active'])->save();
        $body = json_encode(['event' => 'contact.update', 'data' => ['id' => 501], 'accountid' => 77, 'timestamp' => now()->toIso8601String(), 'itemBodies' => [
            ['dataModel' => 'Contact', 'data' => json_encode(['id' => 501, 'firstName' => 'Bea', 'lastName' => 'Lee', 'emails' => ['bea@buyer.test']])],
        ]]);
        $t = (string) now()->getTimestampMs();
        $good = hash_hmac('sha512', $t.'.'.$body, 'soldly-key');

        $this->call('POST', '/crm/webhooks/vaultre', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_VAULTRE_SIGNATURE' => "t={$t},sha512=".str_repeat('0', 128)], $body)->assertStatus(401);
        $old = (string) now()->subMinutes(10)->getTimestampMs();
        $this->call('POST', '/crm/webhooks/vaultre', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_VAULTRE_SIGNATURE' => "t={$old},sha512=".hash_hmac('sha512', $old.'.'.$body, 'soldly-key')], $body)->assertStatus(401);
        $this->call('POST', '/crm/webhooks/vaultre', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_VAULTRE_SIGNATURE' => "t={$t},sha512={$good}"], $body)->assertOk()->assertJson(['records' => 1]);
        $this->assertSame('Bea Lee', Contact::query()->where('email', 'bea@buyer.test')->value('name'));
    }
}
