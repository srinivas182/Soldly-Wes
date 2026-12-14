<?php

namespace Tests\Feature\Partners;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Partners\Models\Partner;
use App\Domain\Partners\Models\PartnerCommission;
use App\Domain\Partners\Models\PartnerPayout;
use App\Domain\Partners\Notifications\PartnerPayoutNotice;
use App\Domain\Partners\PartnerPayouts;
use App\Domain\Partners\Partners;
use App\Domain\Partners\PartnerSettings;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

/** Sprint 40.3: payouts on HQ's settings, approved, paid by Stripe or bank file, with statements. */
class PartnerPayoutsTest extends BillingTestCase
{
    private User $agent;

    private Partner $partner;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        $this->agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
        $this->partner = app(Partners::class)->forAgent($this->agent, $agency->id);
        $referred = Agency::factory()->create(['name' => 'Coastal Homes']);
        $referral = app(Partners::class)->agencySignedUp($referred, $this->partner, 'cam@coastal.test') ?? throw new \RuntimeException;
        foreach ([['in_1', 2980], ['in_2', 2980]] as [$invoice, $cents]) {
            PartnerCommission::query()->create(['partner_id' => $this->partner->id, 'partner_referral_id' => $referral->id, 'agency_id' => $referred->id, 'stripe_invoice_id' => $invoice,
                'base_cents' => 14900, 'rate_percent' => 20, 'amount_cents' => $cents, 'status' => 'available', 'available_at' => now()->subDay()]);
        }
        $this->admin = User::factory()->superAdmin()->withTwoFactor()->create();
    }

    private function hq(): static
    {
        return $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_payouts_are_made_on_hqs_day_once_the_minimum_is_reached(): void
    {
        app(PartnerSettings::class)->save(['min_payout_cents' => 10000, 'payout_day' => 15]);
        Carbon::setTestNow(Carbon::parse('2027-06-15 09:00', 'Australia/Sydney'));
        $this->assertSame(0, app(PartnerPayouts::class)->due()); // $59.60 is under $100

        app(PartnerSettings::class)->save(['min_payout_cents' => 5000]);
        Carbon::setTestNow(Carbon::parse('2027-06-14 09:00', 'Australia/Sydney'));
        $this->assertSame(0, app(PartnerPayouts::class)->due()); // not the day
        Carbon::setTestNow(Carbon::parse('2027-06-15 09:00', 'Australia/Sydney'));
        $this->assertSame(1, app(PartnerPayouts::class)->due());
        Carbon::setTestNow();

        $payout = PartnerPayout::query()->sole();
        $this->assertSame(5960, $payout->amount_cents);
        $this->assertSame('ready', $payout->status);
        $this->assertStringStartsWith('RP-', (string) $payout->statement_number);
        $this->assertSame(2, PartnerCommission::query()->where('partner_payout_id', $payout->id)->count());
        Notification::assertSentTo($this->agent, PartnerPayoutNotice::class, fn (PartnerPayoutNotice $n) => $n->what === 'ready');
        $this->assertSame(0, app(PartnerPayouts::class)->generate()->count()); // nothing twice
    }

    public function test_hq_approves_and_stripe_pays_once_the_partner_has_an_abn_and_account(): void
    {
        Http::fake(['api.stripe.com/v1/transfers' => Http::response(['id' => 'tr_1'])]);
        $payout = app(PartnerPayouts::class)->generate()->sole();

        $this->hq()->post("/admin/partners/payouts/{$payout->id}/approve")->assertRedirect();
        $this->assertSame('failed', $payout->refresh()->status); // no ABN yet
        Notification::assertSentTo($this->agent, PartnerPayoutNotice::class, fn (PartnerPayoutNotice $n) => $n->what === 'failed');

        $this->actingAs($this->agent)->put('/agent/partner/payout-details', ['abn' => '51 824 753 556', 'gst_registered' => true])->assertSessionHasNoErrors();
        $this->partner->refresh()->forceFill(['payout_account_id' => 'acct_p', 'payout_account_ready' => true])->save();
        $this->hq()->post("/admin/partners/payouts/{$payout->id}/approve")->assertRedirect();

        $this->assertSame('paid', $payout->refresh()->status);
        $this->assertSame('tr_1', $payout->transfer_id);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1/transfers') && (int) $r['amount'] === 5960 && $r['destination'] === 'acct_p');
        $this->assertSame(2, PartnerCommission::query()->where('status', 'paid')->count());

        $this->actingAs($this->agent)->get("/agent/partner/statements/{$payout->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->component('partners/statement')->where('rcti', true)->where('total_cents', 5960)->where('gst_cents', 542)->where('supplier.abn', '51 824 753 556')->has('lines', 2));
    }

    public function test_bank_file_payouts_and_cancelling_returns_commission_to_the_wallet(): void
    {
        app(PartnerSettings::class)->save(['method' => 'bank']);
        app(Settings::class)->set('partners.bank', ['bank' => 'CBA', 'user_name' => 'SOLDLY', 'user_id' => '123456', 'bsb' => '062000', 'account' => '12345678', 'account_name' => 'SOLDLY PTY']);
        $this->actingAs($this->agent)->put('/agent/partner/payout-details', ['abn' => '51 824 753 556', 'gst_registered' => false, 'bsb' => '062-001', 'account' => '87654321', 'account_name' => 'SAM AGENT']);
        $payout = app(PartnerPayouts::class)->generate()->sole();

        $this->hq()->post('/admin/partners/payouts/approve-all')->assertRedirect();
        $this->assertSame('approved', $payout->refresh()->status);
        $file = $this->hq()->get('/admin/partners/payouts/bank-file')->assertOk()->getContent();
        $this->assertStringContainsString('062-001 87654321', (string) $file);
        $this->hq()->post("/admin/partners/payouts/{$payout->id}/paid")->assertRedirect();
        $this->assertSame('paid', $payout->refresh()->status);

        $second = PartnerPayout::query()->create(['partner_id' => $this->partner->id, 'period' => '2027-07', 'amount_cents' => 100, 'method' => 'bank', 'status' => 'ready']);
        $this->hq()->post("/admin/partners/payouts/{$second->id}/cancel")->assertRedirect();
        $this->assertSame('cancelled', $second->refresh()->status);
    }

    public function test_hq_sets_the_programme_and_partners_see_it(): void
    {
        $this->hq()->put('/admin/partners/settings', ['enabled' => true, 'rates' => ['agency' => 15, 'agent' => 25, 'partner' => 10], 'term_months' => null, 'cookie_days' => 60,
            'hold_days' => 14, 'min_payout' => '25', 'frequency' => 'weekly', 'payout_day' => 5, 'method' => 'stripe', 'auto_approve' => true, 'agent_leaderboard' => false])->assertSessionHasNoErrors();
        $s = app(PartnerSettings::class)->all();
        $this->assertSame(['agency' => 15.0, 'agent' => 25.0, 'partner' => 10.0], $s['rates']);
        $this->assertSame(2500, $s['min_payout_cents']);
        $this->hq()->get('/admin/partners')->assertInertia(fn (AssertableInertia $page) => $page->component('admin/partners')->where('settings.frequency', 'weekly'));
        $this->actingAs($this->agent)->get('/agent/partner')->assertInertia(fn (AssertableInertia $page) => $page->where('rate', 25)->where('payout.frequency', 'weekly')->where('canManage', true));
        $this->actingAs($this->agent)->get('/admin/partners')->assertForbidden();
    }
}
