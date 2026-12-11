<?php

namespace Tests\Feature\Offer;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Messaging\MessageUsage;
use App\Domain\Offer\Models\ListingOfferSettings;
use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\Notifications\OfferReceived;
use App\Domain\Offer\Notifications\OfferSentToBuyer;
use App\Domain\Offer\Offers;
use App\Domain\Offer\OfferTerms;
use App\Domain\Shared\Outbox\OutboxEvent;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Verification\BuyerIdentity;
use App\Domain\Verification\FinanceProofs;
use App\Domain\Verification\IdCheckUsage;
use App\Domain\Verification\Jwk;
use App\Domain\Verification\Jws;
use App\Domain\Verification\Models\BuyerVerification;
use App\Domain\Verification\Models\FinanceProof;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class BuyerVerificationTest extends TestCase
{
    use RefreshDatabase;

    private const ISSUER = 'https://id.examplebank.test';

    private User $seller;

    private Listing $listing;

    private string $soldlyKey = '';

    private string $bankKey = '';

    /** @var list<HttpRequest> */
    private array $sent = [];

    private ?string $nonce = null;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00', 'Australia/Sydney'));
        config(['inertia.ssr.enabled' => false, 'inbox.inbound_domain' => 'in.soldly.test', 'soldly.domains.house' => 'homes.soldly.test']);
        Notification::fake();
        Storage::fake('local');
        $this->seed([SellerPackageSeeder::class, AgencyPlanSeeder::class]);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->seller = User::factory()->create(['name' => 'Kate Seller']);
        $this->listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'state' => 'QLD',
            'sale_method' => SaleMethod::PrivateTreaty, 'seller_package_id' => SellerPackage::query()->where('slug', 'plus')->value('id')]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function offer(string $name = 'Bea Buyer', int $price = 1200000, ?Listing $listing = null): Offer
    {
        return app(Offers::class)->submit($listing ?? $this->listing, OfferTerms::from(['price' => $price, 'buyer_names' => [$name]]),
            ['name' => $name, 'email' => strtolower(str_replace(' ', '.', $name)).'@buyer.test', 'phone' => '04'.substr((string) crc32($name), 0, 8)], 'web', null, true);
    }

    private function key(): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);

        return $pem;
    }

    /** A ConnectID bank, faked: participants list, discovery, PAR, token and keys. */
    private function connectId(array $claims = []): void
    {
        $this->soldlyKey = $this->key();
        $this->bankKey = $this->key();
        config(['verification.connectid' => [
            'client_id' => 'https://soldly.test/rp', 'signing_key' => $this->soldlyKey, 'signing_kid' => 'soldly-1',
            'participants_uri' => 'https://registry.connectid.test/participants', 'purpose' => 'Verify your identity for your offer on a property',
        ]]);
        Http::fake(function (HttpRequest $r) use ($claims) {
            $this->sent[] = $r;

            return match (true) {
                str_contains($r->url(), 'registry.connectid.test') => Http::response([['OrganisationName' => 'Example Bank', 'AuthorisationServers' => [
                    ['AuthorisationServerId' => 'bank-1', 'CustomerFriendlyName' => 'Example Bank', 'CustomerFriendlyLogoUri' => null, 'OpenIDDiscoveryDocument' => self::ISSUER.'/.well-known/openid-configuration'],
                ]]]),
                str_ends_with($r->url(), '/.well-known/openid-configuration') => Http::response(['issuer' => self::ISSUER, 'authorization_endpoint' => self::ISSUER.'/authorize',
                    'pushed_authorization_request_endpoint' => self::ISSUER.'/par', 'token_endpoint' => self::ISSUER.'/token', 'jwks_uri' => self::ISSUER.'/jwks']),
                str_ends_with($r->url(), '/par') => Http::response(['request_uri' => 'urn:par:abc', 'expires_in' => 60], 201),
                str_ends_with($r->url(), '/jwks') => Http::response(['keys' => [Jwk::fromPrivatePem($this->bankKey, 'bank-key')]]),
                str_ends_with($r->url(), '/token') => Http::response(['access_token' => 'x', 'token_type' => 'Bearer', 'id_token' => Jws::sign([
                    'iss' => self::ISSUER, 'aud' => 'https://soldly.test/rp', 'exp' => time() + 300, 'iat' => time(), 'sub' => 'abc', 'nonce' => $this->nonce,
                    'given_name' => 'Bea', 'family_name' => 'Buyer', 'birthdate' => '1990-04-02', 'txn' => 'txn-123', ...$claims,
                ], $this->bankKey, 'bank-key')]),
                default => Http::response([], 404),
            };
        });
    }

    /** Goes to the bank and comes back. Returns the callback response. */
    private function verifyWithBank(Offer $offer): TestResponse
    {
        $this->post("/offers/{$offer->token}/verify/bank", ['bank' => 'bank-1'])->assertRedirect(self::ISSUER.'/authorize?client_id='.urlencode('https://soldly.test/rp').'&request_uri='.urlencode('urn:par:abc'));
        $par = collect($this->sent)->first(fn (HttpRequest $r) => str_ends_with($r->url(), '/par'));
        $this->assertNotNull($par);
        $request = Jws::verify((string) $par['request'], ['keys' => [Jwk::fromPrivatePem($this->soldlyKey, 'soldly-1')]]);
        $assertion = Jws::verify((string) $par['client_assertion'], ['keys' => [Jwk::fromPrivatePem($this->soldlyKey, 'soldly-1')]]);
        $this->assertSame(self::ISSUER, $assertion['aud']);
        $this->assertSame(['essential' => true], $request['claims']['id_token']['birthdate']);
        $this->assertSame('S256', $request['code_challenge_method']);
        $this->nonce = (string) $request['nonce'];

        return $this->get('/verification/connectid/callback?state='.$request['state'].'&code=the-code&iss='.urlencode(self::ISSUER));
    }

    public function test_a_buyer_verifies_with_their_bank_and_keeps_it_for_other_offers(): void
    {
        $this->connectId();
        $offer = $this->offer();
        $this->get("/offers/{$offer->token}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('identity.verified', null)->where('identity.banks.0.name', 'Example Bank')->where('identity.document', false));

        $this->verifyWithBank($offer)->assertRedirect(Offers::link($offer))->assertSessionHas('status', 'Thanks. Your ID is verified, and the seller can see that.');
        $token = collect($this->sent)->first(fn (HttpRequest $r) => str_ends_with($r->url(), '/token'));
        $this->assertSame('authorization_code', $token['grant_type']);
        $this->assertNotEmpty($token['code_verifier']);

        $v = BuyerVerification::query()->sole();
        $this->assertSame(['verified', 'connectid', 'Bea', 'Buyer', 1990, 'Example Bank'], [$v->status, $v->method, $v->given_name, $v->family_name, $v->birth_year, $v->provider]);
        $this->assertSame(hash('sha256', 'txn-123'), $v->provider_ref);
        $this->assertSame('2027-12-10', $v->expires_at?->setTimezone('Australia/Sydney')->toDateString());
        $this->assertSame(1, (int) DB::table('message_usage')->where('channel', IdCheckUsage::CHANNEL)->where('owner_user_id', $this->seller->id)->sum('segments'));
        $this->assertSame(1, OutboxEvent::query()->where('event_type', 'offer.buyer_verified')->count());

        $this->actingAs($this->seller)->get("/seller/offers/{$this->listing->public_id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('offers.0.identity.method', 'ID verified through Example Bank'));
        auth()->logout();
        $this->get("/offers/{$offer->token}")->assertInertia(fn (AssertableInertia $p) => $p->where('identity.verified.name', 'Bea Buyer')->where('identity.banks', []));

        // The same buyer's next offer, on another listing, is already verified and not charged again.
        $other = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active]);
        $this->assertTrue(BuyerIdentity::verified($this->offer('Bea Buyer', 900000, $other)));
        $this->assertSame(1, (int) DB::table('message_usage')->where('channel', IdCheckUsage::CHANNEL)->sum('segments'));
    }

    public function test_a_token_for_another_request_is_refused(): void
    {
        $this->connectId(['nonce' => 'someone-elses']);
        $offer = $this->offer();
        $this->post("/offers/{$offer->token}/verify/bank", ['bank' => 'bank-1']);
        $par = collect($this->sent)->first(fn (HttpRequest $r) => str_ends_with($r->url(), '/par'));
        $state = Jws::verify((string) $par['request'], ['keys' => [Jwk::fromPrivatePem($this->soldlyKey, 'soldly-1')]])['state'];
        $this->get("/verification/connectid/callback?state={$state}&code=x")->assertRedirect(Offers::link($offer))->assertSessionHas('status', 'Your bank could not confirm your identity. Please try again.');
        $this->assertSame(0, BuyerVerification::query()->count());
        $this->get("/verification/connectid/callback?state={$state}&code=x")->assertSessionHas('status', 'That verification link has expired. Please start again from your offer.');
    }

    public function test_sellers_can_require_id_before_an_offer_reaches_them_or_before_accepting(): void
    {
        $this->connectId();
        ListingOfferSettings::for($this->listing->id)->fill(['require_id' => true, 'require_id_to_offer' => true])->save();
        $offer = $this->offer();
        $this->assertNotNull($offer->held_for_id_at);
        Notification::assertNotSentTo($this->seller, OfferReceived::class);
        Notification::assertSentOnDemand(OfferSentToBuyer::class, fn (OfferSentToBuyer $n) => $n->what === 'verify_needed');
        $this->actingAs($this->seller)->get("/seller/offers/{$this->listing->public_id}")->assertInertia(fn (AssertableInertia $p) => $p->has('offers', 0));
        auth()->logout();
        $this->get("/offers/{$offer->token}")->assertInertia(fn (AssertableInertia $p) => $p->where('offer.held', true)->where('offer.label', 'Waiting for you to verify your ID')->where('id_required', 'offer'));

        $this->verifyWithBank($offer);
        $this->assertNull($offer->fresh()?->held_for_id_at);
        Notification::assertSentTo($this->seller, OfferReceived::class, fn (OfferReceived $n) => $n->what === 'new');
        $this->assertSame(1, OutboxEvent::query()->where('event_type', 'offer.submitted')->count());

        // Required before accepting: an unverified buyer is asked to verify.
        ListingOfferSettings::for($this->listing->id)->fill(['require_id_to_offer' => false])->save();
        $cal = $this->offer('Cal Buyer', 1300000);
        $this->actingAs($this->seller)->post("/seller/offer-responses/{$cal->id}", ['action' => 'accept'])
            ->assertSessionHasErrors(['offer' => 'This listing needs verified ID before an offer is accepted. We have asked the buyer to verify.']);
        Notification::assertSentOnDemand(OfferSentToBuyer::class, fn (OfferSentToBuyer $n) => $n->what === 'verify_needed' && $n->offer->is($cal));
        $this->actingAs($this->seller)->post("/seller/offer-responses/{$offer->id}", ['action' => 'accept'])->assertSessionHas('status');
    }

    public function test_agencies_set_a_default_and_the_room_setting_saves(): void
    {
        $agency = Agency::factory()->create(['offer_require_id' => 'offer']);
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        AgencySubscription::query()->create(['agency_id' => $agency->id, 'agency_plan_id' => AgencyPlan::query()->where('slug', 'pro')->value('id'), 'interval' => BillingInterval::Month, 'status' => SubscriptionStatus::Active]);
        $listing = Listing::factory()->create(['agency_id' => $agency->id, 'status' => ListingStatus::Active]);
        $settings = ListingOfferSettings::for($listing->id);
        $this->assertTrue($settings->require_id && $settings->require_id_to_offer);

        $this->actingAs($principal)->put("/agency/offers/{$listing->public_id}/room-settings", ['transparency' => 'hidden', 'notify_earlier' => true, 'require_id' => 'accept', 'agency_default' => true])->assertSessionHas('status');
        $saved = ListingOfferSettings::for($listing->id);
        $this->assertTrue($saved->require_id);
        $this->assertFalse($saved->require_id_to_offer);
        $this->assertSame('accept', $agency->fresh()?->offer_require_id);
        $this->actingAs($principal)->get("/agency/offers/{$listing->public_id}")->assertInertia(fn (AssertableInertia $p) => $p->where('settings.require_id', 'accept')->where('settings.agency_default', 'accept'));
    }

    public function test_a_document_check_through_the_hosted_provider(): void
    {
        config(['verification.document' => ['base_url' => 'https://docs.provider.test/v1', 'api_key' => 'k', 'webhook_secret' => 'shh']]);
        Http::fake(['docs.provider.test/*' => fn (HttpRequest $r) => Http::response(['url' => 'https://docs.provider.test/capture/'.$r['reference']])]);
        $offer = $this->offer();
        $this->get("/offers/{$offer->token}")->assertInertia(fn (AssertableInertia $p) => $p->where('identity.document', true));
        $response = $this->post("/offers/{$offer->token}/verify/document");
        $response->assertRedirect();
        $this->assertStringStartsWith('https://docs.provider.test/capture/offer-'.$offer->id.'-', (string) $response->headers->get('Location'));
        Http::assertSent(fn (HttpRequest $r) => $r['retain_images'] === false && $r['country'] === 'AU' && $r->hasHeader('Authorization', 'Bearer k'));
        $reference = substr((string) $response->headers->get('Location'), strlen('https://docs.provider.test/capture/'));

        $body = (string) json_encode(['reference' => $reference, 'result' => 'verified', 'given_name' => 'Bea', 'family_name' => 'Buyer', 'date_of_birth' => '1990-04-02', 'id' => 'doc-9']);
        $this->call('POST', 'http://'.config('soldly.domains.platform').'/webhooks/verification/document', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => 'wrong'], $body)->assertStatus(401);
        $this->call('POST', 'http://'.config('soldly.domains.platform').'/webhooks/verification/document', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => hash_hmac('sha256', $body, 'shh')], $body)->assertOk();
        $this->assertSame('ID verified with a document', BuyerVerification::query()->sole()->label());
        $this->assertTrue(BuyerIdentity::verified($offer));
    }

    public function test_finance_badges_say_exactly_what_was_checked(): void
    {
        $ai = new FakeAiClient;
        $this->app->instance(AiClient::class, $ai);
        $offer = $this->offer('Bea Buyer', 1200000);
        $ai->push((string) json_encode(['kind' => 'preapproval', 'lender' => 'Westpac', 'amount' => 1300000, 'expires_on' => '2027-03-03', 'names' => ['Ms Bea M. Buyer']]));
        $this->post("/offers/{$offer->token}/finance", ['file' => UploadedFile::fake()->create('letter.pdf', 200, 'application/pdf'), 'kind' => 'preapproval'])->assertSessionHas('status');

        $proof = FinanceProof::query()->sole();
        $this->assertSame('read', $proof->status);
        $this->assertTrue($proof->name_matches);
        $this->assertSame('document', $ai->calls[0]['content'][0]['type']);
        $this->assertSame('Pre-approval letter seen: Westpac, covers this offer, expires 3 Mar. Not confirmed with the lender.', FinanceProofs::badgeFor($offer));
        $proof->forceFill(['share_amount' => true])->save();
        $this->assertSame('Pre-approval letter seen: Westpac, up to $1,300,000, expires 3 Mar. Not confirmed with the lender.', FinanceProofs::badgeFor($offer));
        $this->actingAs($this->seller)->get("/seller/offers/{$this->listing->public_id}")->assertInertia(fn (AssertableInertia $p) => $p->where('offers.0.finance.text', fn (string $t) => str_contains($t, 'Westpac')));
        auth()->logout();

        // Someone else's letter shows no badge; an expired one disappears.
        $ai->push((string) json_encode(['kind' => 'funds', 'lender' => 'CommBank', 'amount' => 2000000, 'expires_on' => null, 'names' => ['Carl Other']]));
        $this->post("/offers/{$offer->token}/finance", ['file' => UploadedFile::fake()->image('statement.jpg'), 'kind' => 'funds']);
        $this->assertFalse(FinanceProof::query()->latest('id')->first()?->name_matches);
        Carbon::setTestNow(Carbon::parse('2027-03-04 10:00', 'Australia/Sydney'));
        $this->assertNull(FinanceProofs::badgeFor($offer));

        // Files go after 90 days, or when the buyer deletes them.
        Carbon::setTestNow(Carbon::parse('2027-03-15 10:00', 'Australia/Sydney'));
        $this->artisan('soldly:inbox:retention')->expectsOutputToContain('Deleted 2 finance letters older than 90 days.');
        $this->assertSame([], Storage::disk('local')->allFiles('finance'));
        $this->delete("/offers/{$offer->token}/finance/{$proof->id}")->assertSessionHas('status', 'Deleted.');
        $this->assertSame(1, FinanceProof::query()->count());
    }

    public function test_id_checks_count_against_the_agency_allowance_and_are_billed_separately(): void
    {
        $agency = Agency::factory()->create(['stripe_customer_id' => 'cus_1']);
        AgencySubscription::query()->create(['agency_id' => $agency->id, 'agency_plan_id' => AgencyPlan::query()->where('slug', 'pro')->value('id'), 'interval' => BillingInterval::Month, 'status' => SubscriptionStatus::Active]);
        $listing = Listing::factory()->create(['agency_id' => $agency->id, 'status' => ListingStatus::Active]);
        for ($i = 0; $i < 22; $i++) {
            app(IdCheckUsage::class)->record($listing);
        }
        DB::table('message_usage')->insert(['agency_id' => $agency->id, 'period' => '2026-12', 'channel' => 'sms', 'messages' => 10, 'segments' => 10, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(['period' => '2026-12', 'allowance' => 20, 'used' => 22, 'over' => 2, 'price_cents' => 250], app(IdCheckUsage::class)->summary($agency));
        $this->assertSame(10, app(MessageUsage::class)->summary($agency)['used']);

        $stripe = $this->mock(StripeClient::class);
        $stripe->shouldReceive('post')->once()->withArgs(fn (string $path, array $data) => $data['amount'] === 500 && str_contains($data['description'], 'Buyer ID checks'))->andReturn(['id' => 'ii_1']);
        $this->artisan('soldly:messaging:bill', ['period' => '2026-12'])->expectsOutputToContain('1 agencies billed for ID checks in 2026-12.')->assertSuccessful();
        $this->assertSame('ii_1', DB::table('message_usage')->where('channel', IdCheckUsage::CHANNEL)->value('stripe_invoice_item'));
    }

    public function test_the_soldly_team_sets_id_check_allowances_and_agencies_see_their_usage(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/pricing')->assertInertia(fn (AssertableInertia $p) => $p->where('id_checks.allowance.pro', 20)->where('id_checks.overage_cents', 250));
        $this->actingAs($admin)->put('/admin/pricing/id-checks', ['allowance' => ['starter' => 0, 'pro' => 30, 'network' => 80, 'nope' => 5], 'overage_cents' => 300])->assertSessionHas('status', 'id-checks-saved');
        $this->actingAs($admin)->get('/admin/pricing')->assertInertia(fn (AssertableInertia $p) => $p->where('id_checks.allowance', ['starter' => 0, 'pro' => 30, 'network' => 80])->where('id_checks.overage_cents', 300));

        $agency = Agency::factory()->create();
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        AgencySubscription::query()->create(['agency_id' => $agency->id, 'agency_plan_id' => AgencyPlan::query()->where('slug', 'pro')->value('id'), 'interval' => BillingInterval::Month, 'status' => SubscriptionStatus::Active]);
        app(IdCheckUsage::class)->record(Listing::factory()->create(['agency_id' => $agency->id, 'status' => ListingStatus::Active]));
        $this->actingAs($principal)->get('/agency/billing')->assertInertia(fn (AssertableInertia $p) => $p->where('id_checks.used', 1)->where('id_checks.allowance', 30));
    }
}
