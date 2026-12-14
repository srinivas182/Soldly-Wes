<?php

namespace Tests\Feature\Partners;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Partners\Models\PartnerCommission;
use App\Domain\Partners\Models\PartnerReferral;
use App\Domain\Partners\PartnerCommissions;
use App\Domain\Partners\Partners;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

/** Sprint 40.2: commission on every paid monthly fee, before GST, on the referral's locked terms. */
class PartnerCommissionTest extends BillingTestCase
{
    private Agency $referrer;

    private User $agent;

    private Agency $referred;

    private PartnerReferral $referral;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed(AgencyPlanSeeder::class);
        $this->referrer = Agency::factory()->create(['name' => 'Harbour Realty']);
        $this->agent = User::factory()->memberOf($this->referrer, AgencyRole::Agent)->create();
        $this->referred = Agency::factory()->create(['name' => 'Coastal Homes', 'stripe_customer_id' => 'cus_c']);
        $partner = app(Partners::class)->forAgent($this->agent, $this->referrer->id);
        $this->referral = app(Partners::class)->agencySignedUp($this->referred, $partner, 'cam@coastal.test') ?? throw new \RuntimeException;
    }

    /** @return array<string, mixed> */
    private function invoice(string $id, int $amount, ?Carbon $paid = null): array
    {
        return ['id' => $id, 'customer' => 'cus_c', 'amount_paid' => $amount, 'subtotal' => $amount, 'status_transitions' => ['paid_at' => ($paid ?? now())->getTimestamp()],
            'lines' => ['data' => [['description' => 'Pro', 'amount' => $amount]]]];
    }

    public function test_each_paid_month_earns_the_locked_rate_of_the_fee_before_gst_once(): void
    {
        $this->webhook('invoice.paid', $this->invoice('in_1', 16390))->assertOk(); // $149 + GST
        $this->webhook('invoice.paid', $this->invoice('in_1', 16390), 'evt_2')->assertOk(); // the same event again
        $this->webhook('invoice.paid', $this->invoice('in_2', 16390), 'evt_3')->assertOk();

        $commissions = PartnerCommission::query()->orderBy('id')->get();
        $this->assertCount(2, $commissions);
        $this->assertSame(14900, $commissions[0]->base_cents);
        $this->assertSame(2980, $commissions[0]->amount_cents); // 20% of $149
        $this->assertSame('pending', $commissions[0]->status);
        $this->assertSame('active', $this->referral->refresh()->stage());
    }

    public function test_commission_waits_for_the_holding_period_then_joins_the_wallet(): void
    {
        $this->webhook('invoice.paid', $this->invoice('in_1', 16390))->assertOk();
        $partner = $this->referral->partner;
        $this->assertSame(['pending' => 2980, 'available' => 0, 'paid' => 0, 'earned' => 2980, 'this_month' => 2980], app(PartnerCommissions::class)->wallet($partner));

        Carbon::setTestNow(now()->addDays(31));
        $this->assertSame(1, app(PartnerCommissions::class)->release());
        $this->assertSame(2980, app(PartnerCommissions::class)->wallet($partner)['available']);
        Carbon::setTestNow();

        $this->actingAs($this->agent)->get('/agent/partner')->assertInertia(fn (AssertableInertia $page) => $page->where('wallet.available', 2980)->where('funnel.active', 1));
    }

    public function test_a_refund_takes_back_the_same_share(): void
    {
        $this->webhook('invoice.paid', $this->invoice('in_1', 16390))->assertOk();
        $this->webhook('charge.refunded', ['id' => 'ch_1', 'invoice' => 'in_1', 'amount' => 16390, 'amount_refunded' => 8195, 'refunds' => ['data' => []]], 'evt_r1')->assertOk();
        $this->webhook('charge.refunded', ['id' => 'ch_1', 'invoice' => 'in_1', 'amount' => 16390, 'amount_refunded' => 16390, 'refunds' => ['data' => []]], 'evt_r2')->assertOk();

        $reversal = PartnerCommission::query()->where('kind', 'reversal')->sole();
        $this->assertSame(-2980, $reversal->amount_cents);
        $this->assertSame(0, app(PartnerCommissions::class)->wallet($this->referral->partner)['earned']);
    }

    public function test_a_term_ends_commission_and_a_paused_partner_earns_nothing(): void
    {
        $this->referral->forceFill(['term_months' => 12])->save();
        $this->webhook('invoice.paid', $this->invoice('in_1', 16390))->assertOk(); // converts now
        $this->webhook('invoice.paid', $this->invoice('in_13', 16390, now()->addMonths(12)->addDay()), 'evt_13')->assertOk();
        $this->assertSame(1, PartnerCommission::query()->count());

        $this->referral->partner->forceFill(['status' => 'paused'])->save();
        $this->referral->forceFill(['term_months' => null])->save();
        $this->webhook('invoice.paid', $this->invoice('in_2', 16390), 'evt_2')->assertOk();
        $this->assertSame(1, PartnerCommission::query()->count());
    }
}
