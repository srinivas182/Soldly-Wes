<?php

namespace Tests\Feature\Sre;

use App\Domain\Agency\Models\Agency;
use App\Domain\Api\ApiClients;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Api\Webhooks\WebhookDelivery;
use App\Domain\Api\Webhooks\WebhookEndpoint;
use App\Domain\Partners\Models\Partner;
use App\Domain\Partners\PartnerCommissions;
use App\Domain\Partners\Partners;
use App\Domain\Partners\PartnerSettings;
use App\Domain\Syndication\Models\Portal;
use App\Models\User;
use Database\Seeders\PortalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 43.2: socialrealestate.ai members promote Soldly through SRE's API, without a Soldly login. */
class SreReferrersApiTest extends TestCase
{
    use RefreshDatabase;

    private ApiClient $sre;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        Notification::fake();
        Bus::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seed(PortalSeeder::class);
        $portal = Portal::query()->where('connector', 'sre')->firstOrFail();
        ['client' => $this->sre, 'secret' => $secret] = app(ApiClients::class)->create(null, 'socialrealestate.ai', ['listings:read', 'webhooks', 'referrers'], null, $portal->id);
        WebhookEndpoint::query()->create(['api_client_id' => $this->sre->id, 'url' => 'https://sre.test/api/partner/v1/soldly/events', 'secret' => 'whsec_test', 'events' => ['listing.published'], 'status' => 'active']);
        $this->token = (string) $this->postJson('/api/v1/oauth/token', ['grant_type' => 'client_credentials', 'client_id' => $this->sre->client_id, 'client_secret' => $secret])->json('access_token');
        app(PartnerSettings::class)->save(['rates' => ['agency' => 10, 'agent' => 10, 'partner' => 15]]);
    }

    /** @return array<string, mixed> */
    private function member(array $over = []): array
    {
        return [...['account_id' => 'sre_m1', 'name' => 'Mia Member', 'email' => 'Mia@Example.test', 'consented_at' => now()->subMinute()->toIso8601String(), 'consent_version' => '2026-12'], ...$over];
    }

    public function test_sre_creates_a_members_link_once_and_sees_their_results(): void
    {
        $res = $this->withToken($this->token)->postJson('/api/v1/partners/sre/referrers', $this->member())->assertCreated();
        $code = $res->json('data.code');
        $this->assertStringEndsWith('/r/'.$code, $res->json('data.link'));
        $this->assertSame(15, (int) $res->json('data.rate_percent'), 'the same rate as outside partners');

        $this->withToken($this->token)->postJson('/api/v1/partners/sre/referrers', $this->member(['name' => 'Mia M']))->assertOk()->assertJsonPath('data.code', $code);
        $partner = Partner::query()->where('sre_account_id', 'sre_m1')->sole();
        $this->assertSame(['sre', 'Mia M', 'mia@example.test', '2026-12'], [$partner->kind, $partner->name, $partner->email, $partner->consent_version]);

        $this->withToken($this->token)->getJson('/api/v1/partners/sre/referrers/sre_m1')->assertOk()
            ->assertJsonPath('data.funnel.leads', 0)->assertJsonPath('data.commission.paid_cents', 0)->assertJsonPath('data.payout_ready', false);
        $this->withToken($this->token)->getJson('/api/v1/partners/sre/referrers/nobody')->assertNotFound();
    }

    public function test_only_sres_own_client_with_the_scope_can_use_it(): void
    {
        $agency = Agency::factory()->create();
        ['client' => $other, 'secret' => $secret] = app(ApiClients::class)->create($agency, 'Other', ['listings:read'], null);
        $token = (string) $this->postJson('/api/v1/oauth/token', ['grant_type' => 'client_credentials', 'client_id' => $other->client_id, 'client_secret' => $secret])->json('access_token');
        $this->withToken($token)->postJson('/api/v1/partners/sre/referrers', $this->member())->assertForbidden();
        $this->withoutToken()->postJson('/api/v1/partners/sre/referrers', $this->member())->assertUnauthorized();
        $this->withToken($this->token)->postJson('/api/v1/partners/sre/referrers', $this->member(['consented_at' => now()->addDay()->toIso8601String()]))->assertUnprocessable();
    }

    public function test_sre_hears_about_each_step_without_the_referred_persons_details(): void
    {
        $this->withToken($this->token)->postJson('/api/v1/partners/sre/referrers', $this->member())->assertCreated();
        $partner = Partner::query()->where('sre_account_id', 'sre_m1')->sole();

        $partners = app(Partners::class);
        $partners->lead($partner, 'link', 'Cam Coastal', 'cam@coastal.test');
        $agency = Agency::factory()->create(['name' => 'Coastal Homes']);
        $partners->agencySignedUp($agency, null, 'cam@coastal.test');
        $partners->converted($agency->id);
        app(PartnerCommissions::class)->invoicePaid($agency, ['id' => 'in_1', 'amount_paid' => 11000, 'status_transitions' => ['paid_at' => now()->getTimestamp()]]);

        $types = WebhookDelivery::query()->orderBy('id')->pluck('event_type')->all();
        $this->assertSame(['referral.lead', 'referral.trial_started', 'referral.converted', 'commission.earned'], $types);
        $all = json_encode(WebhookDelivery::query()->pluck('payload')->all());
        $this->assertStringNotContainsString('cam@coastal.test', (string) $all);
        $this->assertStringNotContainsString('Cam Coastal', (string) $all);
        $earned = WebhookDelivery::query()->where('event_type', 'commission.earned')->sole()->payload;
        $this->assertSame('sre_m1', $earned['data']['referrer']);
        $this->assertSame(1500, $earned['data']['amount_cents'], '15% of the fee before GST');

        // Other partners never trigger SRE webhooks.
        $agent = User::factory()->create();
        $partners->lead($partners->forOutsider($agent), 'link', 'X', 'x@test.test');
        $this->assertSame(4, WebhookDelivery::query()->count());
    }

    public function test_payout_setup_returns_only_to_sres_own_site(): void
    {
        $this->withToken($this->token)->postJson('/api/v1/partners/sre/referrers', $this->member())->assertCreated();
        $this->withToken($this->token)->postJson('/api/v1/partners/sre/referrers/sre_m1/payout-setup', ['return_url' => 'https://evil.test/back'])->assertUnprocessable();
    }

    public function test_hq_sees_sre_members_and_can_pause_their_links(): void
    {
        $this->withToken($this->token)->postJson('/api/v1/partners/sre/referrers', $this->member())->assertCreated();
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);
        $this->get('/admin/partners?kind=sre')->assertInertia(fn (AssertableInertia $p) => $p->where('sreMembers.total', 1)->where('list.0.kind', 'sre')->where('list.0.name', 'Mia Member (socialrealestate.ai)'));
        $this->put('/admin/partners/sre-members', ['active' => false])->assertSessionHasNoErrors();
        $this->assertSame('paused', Partner::query()->where('sre_account_id', 'sre_m1')->value('status'));
        $this->assertNull(app(Partners::class)->byCode(Partner::query()->where('sre_account_id', 'sre_m1')->value('code')), 'paused links stop working');
    }
}
