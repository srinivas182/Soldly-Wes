<?php

namespace Tests\Feature\Partners;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Partners\Models\PartnerReferral;
use App\Domain\Partners\Partners;
use App\Domain\Partners\PartnerSettings;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 40.1: every agency and agent is a partner; links, clicks, leads and sign-ups are tracked. */
class PartnerLinksTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        Notification::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seed(AgencyPlanSeeder::class);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
    }

    /** @return array<string, mixed> */
    private function join(array $overrides = []): array
    {
        return ['plan' => 'pro', 'interval' => 'month', 'agency_name' => 'Coastal Homes', 'abn' => '51 824 753 556', 'gst_registered' => true,
            'licence_number' => 'abc-12345', 'licence_state' => 'NSW', 'phone' => '02 9000 1234', 'terms' => true, 'name' => 'Cam Coastal',
            'email' => 'cam@coastal.test', 'password' => 'a-long-Passw0rd!', 'password_confirmation' => 'a-long-Passw0rd!', 'email_code' => '123456', ...$overrides];
    }

    public function test_agencies_and_agents_have_their_own_link_and_page(): void
    {
        $this->actingAs($this->principal)->get('/agency/partner')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('partners/dashboard')->where('partner.kind', 'agency')->where('rate', 20)->where('term', null)->where('funnel.clicks', 0));
        $this->actingAs($this->agent)->get('/agent/partner')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('partner.kind', 'agent')->where('partner.link', fn (string $l) => str_ends_with($l, '/r/'.app(Partners::class)->forAgent($this->agent, $this->agency->id)->code)));

        $this->assertSame(app(Partners::class)->forAgency($this->agency)->id, app(Partners::class)->forAgency($this->agency)->id); // one each, kept
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{7}$/', app(Partners::class)->forAgency($this->agency)->code);
    }

    public function test_a_link_counts_one_click_a_day_and_the_first_partner_keeps_the_visitor(): void
    {
        $first = app(Partners::class)->forAgent($this->agent, $this->agency->id);
        $second = app(Partners::class)->forAgency($this->agency);

        $this->get("/r/{$first->code}?to=/pricing")->assertRedirect('/pricing')->assertCookie(Partners::COOKIE, $first->code);
        $this->get("/r/{$first->code}")->assertRedirect('/agencies/join'); // agency sign-up, with the partner kept
        $this->assertSame(1, DB::table('partner_clicks')->where('partner_id', $first->id)->count());

        $this->withCookie(Partners::COOKIE, $first->code)->get("/r/{$second->code}")->assertCookieMissing(Partners::COOKIE);
        $this->get('/r/NOPE123?to=//evil.test')->assertRedirect('/agencies/join');
    }

    public function test_a_demo_request_is_a_lead_and_the_sign_up_converts_it(): void
    {
        $partner = app(Partners::class)->forAgent($this->agent, $this->agency->id);
        $this->withCookie(Partners::COOKIE, $partner->code)
            ->post('/enquiries', ['type' => 'partner', 'name' => 'Cam Coastal', 'email' => 'CAM@coastal.test', 'phone' => '02 9000 1234', 'agency_name' => 'Coastal Homes', 'offices' => 1, 'state' => 'NSW', 'message' => 'Demo please', 'privacy' => true])
            ->assertSessionHasNoErrors();
        $lead = PartnerReferral::query()->sole();
        $this->assertSame('lead', $lead->stage());
        $this->assertSame('cam@coastal.test', $lead->lead_email);

        // Signing up later, without the cookie, still goes to the partner who brought the lead.
        $this->post('/agencies/join', $this->join())->assertRedirect(route('agencies.join.thanks'));
        $lead->refresh();
        $this->assertSame('trial', $lead->stage());
        $this->assertSame('Coastal Homes', $lead->agency?->name);
        $this->assertSame(20.0, $lead->rate_percent);
    }

    public function test_a_typed_code_attributes_the_sign_up_and_terms_are_locked(): void
    {
        $partner = app(Partners::class)->forAgency($this->agency);
        app(PartnerSettings::class)->save(['rates' => ['agency' => 15, 'agent' => 20, 'partner' => 20], 'term_months' => 24]);

        $this->post('/agencies/join', $this->join(['ref' => strtolower($partner->code)]))->assertRedirect(route('agencies.join.thanks'));
        app(PartnerSettings::class)->save(['rates' => ['agency' => 30, 'agent' => 20, 'partner' => 20], 'term_months' => null]);

        $referral = PartnerReferral::query()->sole();
        $this->assertSame($partner->id, $referral->partner_id);
        $this->assertSame(15.0, $referral->rate_percent);
        $this->assertSame(24, $referral->term_months);
    }

    public function test_an_agency_cannot_refer_itself(): void
    {
        $partner = app(Partners::class)->forAgency($this->agency);
        $this->assertNull(app(Partners::class)->agencySignedUp($this->agency, $partner, 'x@harbour.test'));
    }
}
