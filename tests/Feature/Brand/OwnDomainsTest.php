<?php

namespace Tests\Feature\Brand;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Brand\BrandedMail;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Jobs\RegenerateMarketingAssets;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Messaging\EmailDomains;
use App\Domain\Storefront\Domains\DnsLookup;
use App\Domain\Storefront\Domains\OwnDomains;
use App\Domain\Storefront\Domains\StorefrontDomain;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Storefront\Notifications\DomainNotice;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class OwnDomainsTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, array<string, list<string>>> host => type => values */
    private array $dns = [];

    private Agency $agency;

    private Storefront $storefront;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.platform' => 'localhost',
            'soldly.domains.edge_host' => 'edge.soldly.test', 'soldly.domains.edge_ips' => ['203.0.113.10', '203.0.113.11'], 'soldly.domains.tls_ask_key' => 'ask-key',
            'soldly.email_domains.key' => 'AKIA', 'soldly.email_domains.secret' => 'secret']);
        Storage::fake('public');
        Notification::fake();
        $this->seed(AgencyPlanSeeder::class);
        $test = $this;
        $this->app->instance(DnsLookup::class, new class($test) extends DnsLookup
        {
            public function __construct(private readonly OwnDomainsTest $test) {}

            public function records(string $host, string $type): array
            {
                return $this->test->dnsFor($host, $type);
            }
        });
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'status' => AgencyStatus::Active]);
        AgencySubscription::query()->create(['agency_id' => $this->agency->id, 'agency_plan_id' => AgencyPlan::query()->where('slug', 'pro')->value('id'), 'interval' => BillingInterval::Month, 'status' => SubscriptionStatus::Active]);
        $this->storefront = Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour Realty', 'slug' => 'harbour']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['email' => 'pat@harbour.test']);
    }

    /**
     * @return list<string>
     */
    public function dnsFor(string $host, string $type): array
    {
        return $this->dns[$host][$type] ?? [];
    }

    private function token(): string
    {
        return StorefrontDomain::query()->where('storefront_id', $this->storefront->id)->value('token');
    }

    public function test_an_agency_connects_its_domain_with_plain_english_checks_and_it_goes_live(): void
    {
        Queue::fake();
        $this->actingAs($this->principal)->get('/agency/storefront/domain')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/storefront-domain')->where('allowed', true)->where('soldlyAddress', 'harbour.stores.soldly.test')->has('hosts', 0));

        foreach (['https://www.stores.soldly.test', 'not a domain', 'harbour.stores.soldly.test'] as $bad) {
            $this->actingAs($this->principal)->post('/agency/storefront/domain', ['domain' => $bad])->assertSessionHasErrors('domain');
        }
        $this->actingAs($this->principal)->post('/agency/storefront/domain', ['domain' => 'https://www.HarbourRealty.com.au/about'])->assertSessionHasNoErrors();
        $this->assertSame(['harbourrealty.com.au', 'www.harbourrealty.com.au'], StorefrontDomain::query()->orderBy('host')->pluck('host')->all());

        // Nothing set up yet: plain words, still waiting, SoldSolo address still used.
        $this->actingAs($this->principal)->get('/agency/storefront/domain')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('hosts.0.status', 'waiting')->where('records.0', ['type' => 'CNAME', 'name' => 'www', 'value' => 'edge.soldly.test', 'why' => 'Sends www.harbourrealty.com.au to your storefront.'])
            ->where('records.3.value', 'soldly-verify='.$this->token())
            ->where('hosts.0.error', fn (string $e) => str_contains($e, 'TXT record named _soldly')));
        $this->assertNull($this->storefront->refresh()->domain);

        // www still points to the old website.
        $this->dns = [
            '_soldly.harbourrealty.com.au' => ['TXT' => ['soldly-verify='.$this->token()]],
            'www.harbourrealty.com.au' => ['A' => ['192.0.2.55']],
        ];
        $problems = app(OwnDomains::class)->check($this->storefront);
        $this->assertContains('www.harbourrealty.com.au points to 192.0.2.55 (probably your old website). Change it to 203.0.113.10 and 203.0.113.11.', $problems);
        $this->assertNull($this->storefront->refresh()->domain);

        // Fixed: www by CNAME, the bare domain by A records.
        $this->dns['www.harbourrealty.com.au'] = ['CNAME' => ['edge.soldly.test']];
        $this->dns['harbourrealty.com.au'] = ['A' => ['203.0.113.10', '203.0.113.11']];
        $this->actingAs($this->principal)->post('/agency/storefront/domain/check')->assertSessionHas('status', 'Everything is right. Your storefront is live on your domain.');
        $this->assertSame('www.harbourrealty.com.au', $this->storefront->refresh()->domain);
        $this->assertSame('https://www.harbourrealty.com.au/', str_replace('http://', 'https://', $this->storefront->url()));
        Notification::assertSentTo(new AnonymousNotifiable, DomainNotice::class, fn (DomainNotice $n, array $channels, AnonymousNotifiable $to) => $n->what === 'live' && in_array('pat@harbour.test', (array) $to->routes['mail'], true));
        $this->assertDatabaseHas('outbox_events', ['event_type' => 'domain.activated', 'aggregate_id' => $this->storefront->id]);

        // Both hosts serve the storefront; the SoldSolo address and the bare host redirect to www.
        $this->get('http://www.harbourrealty.com.au/')->assertOk();
        $this->get('http://harbour.stores.soldly.test/properties')->assertStatus(301)->assertRedirect('http://www.harbourrealty.com.au/properties');
        $this->get('http://harbourrealty.com.au/')->assertStatus(301)->assertRedirect('http://www.harbourrealty.com.au/');

        // Certificates only for live hosts and SoldSolo's own addresses, and only with the key.
        $this->get('/internal/tls/allow?key=ask-key&domain=www.harbourrealty.com.au')->assertOk();
        $this->get('/internal/tls/allow?key=ask-key&domain=harbour.stores.soldly.test')->assertOk();
        $this->get('/internal/tls/allow?key=ask-key&domain=developers.soldly.test')->assertOk();
        $this->get('/internal/tls/allow?key=ask-key&domain=evil.example')->assertNotFound();
        $this->get('/internal/tls/allow?key=ask-key&domain=nobody.stores.soldly.test')->assertNotFound();
        $this->get('/internal/tls/allow?key=wrong&domain=www.harbourrealty.com.au')->assertForbidden();

        // The daily check finds it broken: links fall back, the principal is told, then it recovers.
        $this->travel(2)->days();
        $this->dns['www.harbourrealty.com.au'] = ['A' => ['192.0.2.55']];
        $this->dns['harbourrealty.com.au'] = [];
        $this->artisan('soldly:domains:check')->assertSuccessful();
        $this->assertNull($this->storefront->refresh()->domain);
        $this->assertSame('failing', StorefrontDomain::query()->where('host', 'www.harbourrealty.com.au')->value('status'));
        Notification::assertSentTo(new AnonymousNotifiable, DomainNotice::class, fn (DomainNotice $n) => $n->what === 'failing' && $n->problems !== []);
        $this->get('http://harbour.stores.soldly.test/')->assertOk();
        $this->dns['www.harbourrealty.com.au'] = ['CNAME' => ['edge.soldly.test']];
        $this->travel(2)->days();
        $this->artisan('soldly:domains:check')->assertSuccessful();
        $this->assertSame('www.harbourrealty.com.au', $this->storefront->refresh()->domain);

        // Removing it puts the storefront back on its SoldSolo address.
        $this->actingAs($this->principal)->delete('/agency/storefront/domain')->assertSessionHasNoErrors();
        $this->assertNull($this->storefront->refresh()->domain);
        $this->assertSame(0, StorefrontDomain::query()->count());
        $this->get('/internal/tls/allow?key=ask-key&domain=www.harbourrealty.com.au')->assertNotFound();
    }

    public function test_a_domain_works_with_only_the_bare_host_and_cannot_be_taken_twice(): void
    {
        $this->actingAs($this->principal)->post('/agency/storefront/domain', ['domain' => 'harbourrealty.com.au'])->assertSessionHasNoErrors();
        $this->dns = ['_soldly.harbourrealty.com.au' => ['TXT' => ['soldly-verify='.$this->token()]], 'harbourrealty.com.au' => ['A' => ['203.0.113.10']]];
        app(OwnDomains::class)->check($this->storefront);
        $this->assertSame('harbourrealty.com.au', $this->storefront->refresh()->domain);

        $other = Agency::factory()->create(['status' => AgencyStatus::Active]);
        AgencySubscription::query()->create(['agency_id' => $other->id, 'agency_plan_id' => AgencyPlan::query()->where('slug', 'pro')->value('id'), 'interval' => BillingInterval::Month, 'status' => SubscriptionStatus::Active]);
        Storefront::query()->create(['agency_id' => $other->id, 'name' => 'Other', 'slug' => 'other']);
        $boss = User::factory()->memberOf($other, AgencyRole::Principal)->create();
        $this->actingAs($boss)->post('/agency/storefront/domain', ['domain' => 'www.harbourrealty.com.au'])->assertSessionHasErrors('domain');

        // Starter agencies are asked to change plan.
        $starter = Agency::factory()->create(['status' => AgencyStatus::Active]);
        AgencySubscription::query()->create(['agency_id' => $starter->id, 'agency_plan_id' => AgencyPlan::query()->where('slug', 'starter')->value('id'), 'interval' => BillingInterval::Month, 'status' => SubscriptionStatus::Active]);
        Storefront::query()->create(['agency_id' => $starter->id, 'name' => 'Starter', 'slug' => 'starter']);
        $starterBoss = User::factory()->memberOf($starter, AgencyRole::Principal)->create();
        $this->actingAs($starterBoss)->get('/agency/storefront/domain')->assertInertia(fn (AssertableInertia $page) => $page->where('allowed', false));
        $this->actingAs($starterBoss)->post('/agency/storefront/domain', ['domain' => 'starter.com.au'])->assertSessionHasErrors('domain');

        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->get('/agency/storefront/domain')->assertForbidden();
    }

    public function test_agencies_send_email_from_their_own_domain_once_dkim_is_verified(): void
    {
        $verified = false;
        Http::fake(function (ClientRequest $request) use (&$verified) {
            if ($request->method() === 'GET') {
                return $verified ? Http::response(['VerifiedForSendingStatus' => true, 'DkimAttributes' => ['Status' => 'SUCCESS', 'Tokens' => ['t1', 't2', 't3']]]) : Http::response([], 404);
            }
            if ($request->method() === 'DELETE') {
                return Http::response([]);
            }

            return Http::response(['DkimAttributes' => ['Tokens' => ['t1', 't2', 't3'], 'Status' => 'PENDING']]);
        });

        $this->assertSame((string) config('mail.from.address'), EmailDomains::fromAddress($this->agency));
        $this->actingAs($this->principal)->post('/agency/storefront/email-domain', ['email_domain' => 'harbourrealty.com.au', 'local_part' => 'Sales'])->assertSessionHasNoErrors();
        Http::assertSent(fn (ClientRequest $r) => $r->method() === 'POST' && str_contains($r->url(), 'email.ap-southeast-2.amazonaws.com/v2/email/identities')
            && (json_decode($r->body(), true)['EmailIdentity'] ?? null) === 'harbourrealty.com.au' && str_starts_with($r->header('authorization')[0] ?? '', 'AWS4-HMAC-SHA256'));
        $this->actingAs($this->principal)->get('/agency/storefront/domain')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('email.status', 'pending')->where('email.from', 'sales@harbourrealty.com.au')
            ->where('emailRecords.0', ['type' => 'CNAME', 'name' => 't1._domainkey', 'value' => 't1.dkim.amazonses.com']));
        $this->assertSame((string) config('mail.from.address'), EmailDomains::fromAddress($this->agency), 'not until verified');

        $verified = true;
        $this->actingAs($this->principal)->post('/agency/storefront/email-domain/check')->assertSessionHas('status', 'Verified. Your emails now come from your domain.');
        $this->assertSame('sales@harbourrealty.com.au', EmailDomains::fromAddress($this->agency));
        $this->assertSame('sales@harbourrealty.com.au', BrandedMail::for($this->agency)->from[0] ?? null);

        $this->actingAs($this->principal)->post('/agency/storefront/email-domain', ['email_domain' => 'x.com.au', 'local_part' => 'bad address'])->assertSessionHasErrors('local_part');
        $this->actingAs($this->principal)->delete('/agency/storefront/email-domain')->assertSessionHasNoErrors();
        $this->assertSame((string) config('mail.from.address'), EmailDomains::fromAddress($this->agency));
    }

    public function test_going_live_remakes_pieces_so_qr_codes_use_the_new_address(): void
    {
        Queue::fake();
        $listing = Listing::factory()->create(['agency_id' => $this->agency->id, 'status' => ListingStatus::Active, 'price_max' => null]);
        $this->actingAs($this->principal)->post('/agency/storefront/domain', ['domain' => 'harbourrealty.com.au'])->assertSessionHasNoErrors();
        $this->dns = ['_soldly.harbourrealty.com.au' => ['TXT' => ['soldly-verify='.$this->token()]], 'www.harbourrealty.com.au' => ['CNAME' => ['edge.soldly.test']]];
        app(OwnDomains::class)->check($this->storefront);
        Queue::assertPushed(RegenerateMarketingAssets::class, fn (RegenerateMarketingAssets $job) => $job->listingId === $listing->id);
    }
}
