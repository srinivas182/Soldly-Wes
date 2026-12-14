<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Models\Refund;
use App\Domain\Billing\Partners\PartnerStatementReady;
use App\Domain\Billing\Partners\PartnerStatements;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 35.8: the monthly partner revenue statement, its split and its check against Stripe. */
class PartnerStatementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-04-02 09:00:00', 'Australia/Sydney'));
        config(['inertia.ssr.enabled' => false, 'services.stripe.secret' => '']);
        Notification::fake();
        $this->admin = User::factory()->superAdmin()->withTwoFactor()->create();
        // March 2027 (Sydney): two of SoldSolo's own orders, one agency storefront sale, one April order.
        $this->order(OrderKind::Subscription, 49500, 4500, '2027-03-05');
        $seller = $this->order(OrderKind::SellerPackage, 110000, 10000, '2027-03-20');
        $this->order(OrderKind::SellerPackage, 99900, 9082, '2027-03-21', 'acct_agency'); // the agency's money
        $this->order(OrderKind::Subscription, 49500, 4500, '2027-04-01 10:00');
        Refund::query()->create(['order_id' => $seller->id, 'amount_cents' => 11000, 'reason' => 'Changed mind', 'status' => 'succeeded'])
            ->forceFill(['created_at' => Carbon::parse('2027-03-25', 'Australia/Sydney')])->save();
    }

    private function order(OrderKind $kind, int $total, int $gst, string $paid, ?string $account = null): Order
    {
        $order = Order::query()->create(['kind' => $kind, 'buyer_name' => 'Buyer', 'buyer_email' => 'b@example.com', 'subtotal_cents' => $total, 'total_cents' => $total, 'gst_cents' => $gst]);
        $order->forceFill(['status' => OrderStatus::Paid, 'paid_at' => Carbon::parse($paid, 'Australia/Sydney'), 'stripe_account' => $account])->save();

        return $order;
    }

    public function test_the_month_is_split_from_soldsolos_own_revenue_less_refunds_and_gst(): void
    {
        $s = app(PartnerStatements::class)->generate('2027-03', $this->admin);

        $this->assertSame(159500, $s['gross_cents']); // not the agency's sale, not April's
        $this->assertSame(11000, $s['refunds_cents']);
        $this->assertSame(14500 - 1000, $s['gst_cents']); // GST in the refund comes back off
        $this->assertSame(159500 - 11000 - 13500, $s['net_cents']);
        $this->assertSame([67500, 67500], array_column($s['partners'], 'cents'));
        $this->assertFalse($s['reconciliation']['stripe_available']);
        $this->assertDatabaseHas('partner_statements', ['period' => '2027-03']);
    }

    public function test_stripe_fees_platform_fees_and_payouts_come_from_stripe_and_differences_show(): void
    {
        config(['services.stripe.secret' => 'sk_test_x']);
        Http::fake([
            'api.stripe.com/v1/balance_transactions*' => Http::sequence()
                ->push(['data' => [['id' => 'txn_1', 'type' => 'charge', 'amount' => 49500, 'fee' => 900], ['id' => 'txn_2', 'type' => 'charge', 'amount' => 110000, 'fee' => 1800]], 'has_more' => true])
                ->push(['data' => [['id' => 'txn_3', 'type' => 'application_fee', 'amount' => 2000, 'fee' => 0], ['id' => 'txn_4', 'type' => 'refund', 'amount' => -11000, 'fee' => 0],
                    ['id' => 'txn_5', 'type' => 'payout', 'amount' => -100000, 'fee' => 0]], 'has_more' => false]),
            'api.stripe.com/v1/payouts*' => Http::response(['data' => [['id' => 'po_1', 'amount' => 100000, 'status' => 'paid'], ['id' => 'po_2', 'amount' => 5000, 'status' => 'failed']], 'has_more' => false]),
        ]);
        $s = app(PartnerStatements::class)->generate('2027-03');

        $this->assertSame(2000, $s['application_fees_cents']);
        $this->assertSame(2700, $s['stripe_fees_cents']);
        $this->assertSame(159500 + 2000 - 11000 - 13500 - 2700, $s['net_cents']);
        $this->assertTrue($s['reconciliation']['stripe_available']);
        $this->assertSame(0, $s['reconciliation']['difference_cents']);
        $this->assertSame(100000, $s['reconciliation']['payouts_cents']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'starting_after=txn_2'));
    }

    public function test_the_split_follows_hq_settings_and_the_statement_is_emailed_with_its_csv(): void
    {
        $this->actingAs($this->admin)->post('/admin/partner-statements/settings', ['partner_a_name' => 'Mayura Consultancy Services', 'partner_a_email' => 'mcs@example.com',
            'partner_b_name' => 'Partner Pty Ltd', 'partner_b_email' => 'au@example.com', 'split_a_percent' => 40])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/admin/partner-statements/2027-03')->assertRedirect('/admin/partner-statements?period=2027-03');
        $this->actingAs($this->admin)->post('/admin/partner-statements/2027-03/send')->assertSessionHas('status', 'Statement emailed to 2 partners.');

        Notification::assertSentOnDemandTimes(PartnerStatementReady::class, 2);
        Notification::assertSentOnDemand(PartnerStatementReady::class, function (PartnerStatementReady $n, array $channels, AnonymousNotifiable $to) {
            return in_array($to->routes['mail'], ['mcs@example.com', 'au@example.com'], true) && $n->statement['partners'][0]['cents'] === 54000
                && str_contains($n->csv, '"Partner Pty Ltd (60%)",810.00');
        });
        $this->assertNotNull(app(PartnerStatements::class)->find('2027-03')['sent_at'] ?? null);

        $csv = $this->actingAs($this->admin)->get('/admin/partner-statements/2027-03.csv')->assertOk()->getContent();
        $this->assertStringContainsString('"Amount to share",1350.00', (string) $csv);
    }

    public function test_monthly_run_works_out_last_month_and_only_super_admins_see_it(): void
    {
        $this->assertSame(0, app(PartnerStatements::class)->monthly()); // no partner emails yet, still kept
        $this->assertDatabaseHas('partner_statements', ['period' => '2027-03']);

        $this->actingAs($this->admin)->get('/admin/partner-statements')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/partner-statements')->where('period', '2027-03')->where('statement.net_cents', 135000));
        $support = User::factory()->support()->withTwoFactor()->create();
        $this->actingAs($support)->get('/admin/partner-statements')->assertForbidden();
        $this->actingAs($this->admin)->post('/admin/partner-statements/2027-09')->assertStatus(422); // not started
    }
}
