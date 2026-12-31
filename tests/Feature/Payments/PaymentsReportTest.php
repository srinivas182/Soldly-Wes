<?php

namespace Tests\Feature\Payments;

use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Sre\SrePayment;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

/** Sprint 48.4: HQ's payments report by method, SRE payments and what needs a look. */
class PaymentsReportTest extends BillingTestCase
{
    private function paidOrder(string $method, int $cents, array $over = []): Order
    {
        return Order::query()->create([...[
            'public_id' => Str::lower((string) Str::ulid()), 'kind' => OrderKind::SellerPackage, 'status' => OrderStatus::Paid, 'buyer_name' => 'Kate', 'buyer_email' => 'k@example.com',
            'subtotal_cents' => $cents, 'discount_cents' => 0, 'total_cents' => $cents, 'gst_cents' => 0, 'payment_method' => $method, 'paid_at' => now(),
        ], ...$over]);
    }

    public function test_hq_sees_how_sellers_paid_what_went_to_sre_and_what_needs_a_look(): void
    {
        $this->paidOrder('card', 100000);
        $this->paidOrder('card', 50000);
        $this->paidOrder('property_credit', 142450);
        $this->paidOrder('afterpay_clearpay', 30000, ['agency_id' => Agency::factory()->create()->id]); // an agency's own sale: not in HQ's report
        $this->paidOrder('campaignagent', 99000, ['status' => OrderStatus::Pending, 'paid_at' => null, 'pay_later_partner' => 'campaignagent', 'pay_later_status' => 'awaiting', 'created_at' => now()->subDays(5)]);
        SrePayment::query()->create(['kind' => 'package_part', 'payer' => 'user', 'amount_cents' => 19900, 'status' => 'paid', 'paid_at' => now()]);
        SrePayment::query()->create(['kind' => 'package', 'payer' => 'agency', 'amount_cents' => 39900, 'status' => 'failed', 'last_error' => 'Your card was declined.']);

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->get('/admin/payments-report')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('admin/payments-report')
                ->where('report.methods.0', ['method' => 'card', 'label' => 'Card', 'orders' => 2, 'cents' => 150000])
                ->where('report.methods.1.label', 'Property.Credit (at settlement)')->has('report.methods', 2)
                ->where('report.sre.paid_cents', 19900)->where('report.sre.waiting', 1)
                ->has('report.attention', 2)->has('months', 12));
        $this->get('/admin/payments-report?period=2026-13')->assertNotFound();
        $this->actingAs(User::factory()->create())->get('/admin/payments-report')->assertForbidden();
    }

    /** PAYM-01 (QA round 2): the month's payments download as a CSV with GST in its own column. */
    public function test_hq_downloads_every_payment_of_a_month_with_gst_shown_separately(): void
    {
        $agency = Agency::factory()->create(['name' => 'Northbank Property']);
        $this->paidOrder('card', 76450, ['gst_cents' => 6950, 'buyer_name' => 'Kate Wilson', 'paid_at' => now()->setTimezone('Australia/Sydney')->startOfMonth()->utc()]); // the start of the Sydney month, saved in UTC (failed in a month's first 2 days)
        $this->paidOrder('card', 69500, ['gst_cents' => 6318, 'agency_id' => $agency->id, 'stripe_account' => 'acct_1', 'refunded_cents' => 1000, 'status' => OrderStatus::PartlyRefunded]);
        $this->paidOrder('card', 50000, ['buyer_name' => '=HYPERLINK("x")']); // a formula in a name is not run by a spreadsheet
        $this->paidOrder('card', 12300, ['paid_at' => now()->subMonths(2)]); // another month
        $this->paidOrder('card', 99000, ['status' => OrderStatus::Pending, 'paid_at' => now()]); // not paid

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $period = now('Australia/Sydney')->format('Y-m');
        $response = $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->get("/admin/payments-report.csv?period={$period}")->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertHeader('Content-Disposition', "attachment; filename=\"payments-{$period}.csv\"");
        $lines = array_values(array_filter(explode("\n", (string) $response->getContent())));
        $this->assertSame('date,receipt,buyer,buyer_email,for,listing,paid_to,method,total_inc_gst,gst,total_ex_gst,refunded,status', $lines[0]);
        $this->assertCount(4, $lines);
        $this->assertStringContainsString('"Kate Wilson",k@example.com,"Seller package",,Soldly,Card,764.50,69.50,695.00,0.00,Paid', str_replace('SoldSolo', 'Soldly', $lines[1]));
        $this->assertStringContainsString('"Northbank Property",Card,695.00,63.18,631.82,10.00,"Partly refunded"', $lines[2]);
        $this->assertStringContainsString("\"'=HYPERLINK", $lines[3]);

        // An empty month still has its headings; a bad month is not found; others cannot download.
        $this->get('/admin/payments-report.csv?period=2020-01')->assertOk()->assertSeeText('date,receipt');
        $this->get('/admin/payments-report.csv?period=2026-13')->assertNotFound();
        $this->actingAs(User::factory()->create())->get("/admin/payments-report.csv?period={$period}")->assertForbidden();
    }
}
