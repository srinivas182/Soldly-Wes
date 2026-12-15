<?php

namespace Tests\Feature\Sre;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Partners\Partners;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Sre\Statements\SreStatements;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Sprint 43.3: Soldly users who join socialrealestate.ai through Soldly earn Soldly its referral fee. */
class SreMembershipReferralsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['sre.base_url' => 'https://sre.test', 'sre.events_secret' => 'events-secret']);
    }

    /** @param  array<string, mixed>  $event */
    private function event(array $event, string $id): TestResponse
    {
        $body = (string) json_encode($event);
        $t = time();

        return $this->call('POST', '/api/v1/partners/sre/events', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_SOLDLY_SIGNATURE' => 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$body, 'events-secret'),
            'HTTP_SOLDLY_EVENT_ID' => $id,
        ], $body);
    }

    public function test_the_join_link_credits_soldly_and_carries_the_agencys_partner_code(): void
    {
        $agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        $code = app(Partners::class)->forAgency($agency)->code;

        $location = (string) $this->actingAs($principal)->get('/agency/socialrealestate/join')->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://sre.test/join?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $q);
        $this->assertSame(['soldly', $code], [$q['partner'] ?? null, $q['referrer'] ?? null]);
    }

    public function test_paid_memberships_are_recorded_once_and_earn_the_referral_fee_on_the_statement(): void
    {
        app(Settings::class)->set('sre.referral_percent', 10);
        $paid = ['type' => 'referral.paid', 'data' => ['account_id' => 'sre_a1', 'referrer' => 'ABCD234', 'plan' => 'Agency Pro', 'amount_cents' => 20000, 'paid_at' => '2027-03-10T01:00:00Z']];
        $this->event($paid, 'evt_1')->assertOk();
        $this->event($paid, 'evt_1')->assertOk(); // the same event again changes nothing
        $this->event(['type' => 'referral.paid', 'data' => ['account_id' => 'sre_a2', 'amount_cents' => 10000, 'paid_at' => '2027-03-31T14:30:00Z']], 'evt_2')->assertOk(); // 1 April in Sydney
        $this->event(['type' => 'referral.paid', 'data' => ['account_id' => 'sre_a3', 'amount_cents' => 'lots', 'paid_at' => 'soon']], 'evt_3')->assertUnprocessable();

        $this->assertSame(2, DB::table('sre_membership_referrals')->count());
        $march = app(SreStatements::class)->totals('2027-03');
        $this->assertSame([20000, 1, 2000, -2000], [$march['membership_cents'], $march['memberships'], $march['referral_cents'], $march['net_cents']]);
        $this->assertSame(10000, app(SreStatements::class)->totals('2027-04')['membership_cents']);
    }
}
