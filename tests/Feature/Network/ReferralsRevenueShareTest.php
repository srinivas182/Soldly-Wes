<?php

namespace Tests\Feature\Network;

use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Pipeline;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Network\Models\Earning;
use App\Domain\Network\Models\NetworkMember;
use App\Domain\Network\Models\PayoutRun;
use App\Domain\Network\Models\Referral;
use App\Domain\Network\Notifications\NetworkNotice;
use App\Domain\Network\Payouts;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 18.3: referrals, revenue share and payouts. */
class ReferralsRevenueShareTest extends TestCase
{
    use MakesNetworks, RefreshDatabase;

    private const SITE = 'http://harbour.stores.soldly.test';

    private const APP = 'http://localhost';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->makeNetwork();
        config(['services.stripe.secret' => 'sk_test_123']);
    }

    private function member(User $user): NetworkMember
    {
        return NetworkMember::query()->where('user_id', $user->id)->sole();
    }

    private function rules(array $overrides = []): void
    {
        $this->actingAs($this->principal)->put(self::APP.'/agency/network/earnings/settings', [
            'referral_fees' => ['buyer' => 10, 'seller' => 20, 'landlord' => 15], 'network_share_percent' => 20, 'recruitment_enabled' => true,
            'recruitment_levels' => [10, 5], 'recruitment_months' => 36, 'payout_mode' => 'approve', 'payout_frequency' => 'monthly', 'payout_min' => 50,
            'payout_add_gst' => true, 'legal_review' => true, ...$overrides,
        ])->assertSessionHasNoErrors();
    }

    private function settle(User $agent, int $price = 1000000, string $percent = '2.00'): PipelineDeal
    {
        $listing = Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $agent->id, 'status' => ListingStatus::Sold]);
        $deal = PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $agent->id, 'name' => 'Vendor', 'address' => '1 Test St', 'source' => 'manual',
            'stage' => 'sold', 'expected_price' => $price, 'commission_percent' => $percent, 'listing_id' => $listing->id]);
        app(Pipeline::class)->move($deal, 'settled', null);

        return $deal;
    }

    public function test_a_referral_goes_to_an_agent_who_accepts_or_passes_it_back(): void
    {
        $this->rules();
        $alex = $this->activeAgent('Alex Agent');
        $bea = $this->activeAgent('Bea Broker');
        $cy = $this->activeAgent('Cy Closer');

        $this->actingAs($alex)->post(self::APP.'/agent/referrals', ['kind' => 'seller', 'client_name' => 'Sam Seller', 'client_email' => 'sam@example.test', 'receiver_user_id' => $bea->id, 'consent' => true])
            ->assertSessionHasErrors('address');
        $this->actingAs($alex)->post(self::APP.'/agent/referrals', ['kind' => 'seller', 'client_name' => 'Sam Seller', 'client_email' => 'sam@example.test', 'address' => '4 Rose Lane, Manly',
            'receiver_user_id' => $alex->id, 'consent' => true])->assertSessionHasErrors('receiver_user_id'); // not to yourself
        $this->actingAs($alex)->post(self::APP.'/agent/referrals', ['kind' => 'seller', 'client_name' => 'Sam Seller', 'client_email' => 'sam@example.test', 'address' => '4 Rose Lane, Manly',
            'receiver_user_id' => $bea->id, 'consent' => true])->assertSessionHasNoErrors();
        $referral = Referral::query()->sole();
        $this->assertSame(['offered', '20.00'], [$referral->status, $referral->fee_percent]);
        Notification::assertSentTo($bea, NetworkNotice::class, fn (NetworkNotice $n) => $n->kind === 'referral');

        $this->actingAs($cy)->post(self::APP."/agent/referrals/{$referral->id}/accept")->assertForbidden(); // not Cy's
        $this->actingAs($bea)->post(self::APP."/agent/referrals/{$referral->id}/decline", ['note' => 'Too far away'])->assertSessionHasNoErrors();
        $this->assertNull($referral->refresh()->receiver_user_id);
        Notification::assertSentTo($this->principal, NetworkNotice::class, fn (NetworkNotice $n) => $n->kind === 'referral_unassigned');

        $this->actingAs($this->principal)->post(self::APP."/agency/network/referrals/{$referral->id}/assign", ['receiver_user_id' => $bea->id])->assertSessionHasErrors('receiver_user_id'); // she passed
        $this->actingAs($this->principal)->post(self::APP."/agency/network/referrals/{$referral->id}/assign", ['receiver_user_id' => $cy->id])->assertSessionHasNoErrors();
        $this->travel(49)->hours();
        $this->artisan('soldly:network:referrals')->expectsOutputToContain('returned to the network: 1.');
        $this->travelBack();
        $this->actingAs($this->principal)->post(self::APP."/agency/network/referrals/{$referral->id}/assign", ['receiver_user_id' => $this->principal->id])->assertSessionHasNoErrors();
        $this->actingAs($this->principal)->post(self::APP."/agent/referrals/{$referral->id}/accept")->assertNotFound(); // principals aren't network members

        $referral->forceFill(['receiver_user_id' => $cy->id, 'respond_by' => now()->addDay()])->save();
        $this->actingAs($cy)->post(self::APP."/agent/referrals/{$referral->id}/accept")->assertSessionHasNoErrors();
        $referral->refresh();
        $deal = PipelineDeal::query()->findOrFail($referral->deal_id);
        $this->assertSame([$cy->id, 'referral', '4 Rose Lane, Manly'], [$deal->agent_id, $deal->source, $deal->address]);
        Notification::assertSentTo($alex, NetworkNotice::class, fn (NetworkNotice $n) => $n->kind === 'referral_update');

        $this->actingAs($cy)->get(self::APP.'/agent/referrals')->assertInertia(fn (AssertableInertia $page) => $page->component('areas/agent/referrals')
            ->has('received', 1)->where('received.0.status', 'accepted')->where('fees.seller', 20));
    }

    public function test_anyone_can_refer_from_the_network_storefront(): void
    {
        $this->get(self::SITE.'/refer')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('storefront/refer')->where('storefront.has_network', true));
        $this->post(self::SITE.'/refer', ['your_name' => 'Mo Broker', 'your_email' => 'mo@finance.test', 'kind' => 'buyer', 'client_name' => 'Bo Buyer', 'consent' => true])
            ->assertSessionHasErrors('client_email');
        $this->post(self::SITE.'/refer', ['your_name' => 'Mo Broker', 'your_email' => 'mo@finance.test', 'kind' => 'buyer', 'client_name' => 'Bo Buyer', 'client_phone' => '0400 000 000', 'consent' => true])
            ->assertSessionHas('status');
        $this->assertSame(['mo@finance.test', null], [Referral::query()->sole()->referrer_email, Referral::query()->sole()->receiver_user_id]);
        $this->get('http://homes.soldly.test/refer')->assertNotFound();
    }

    public function test_sales_pay_referral_fees_and_revenue_share_from_the_networks_cut_only(): void
    {
        $alex = $this->activeAgent('Alex Agent');
        $bea = $this->activeAgent('Bea Broker');
        $cy = $this->activeAgent('Cy Closer');
        $this->member($bea)->forceFill(['sponsor_member_id' => $this->member($alex)->id])->save();
        $this->member($cy)->forceFill(['sponsor_member_id' => $this->member($bea)->id, 'gst_registered' => false])->save();
        $this->member($bea)->forceFill(['gst_registered' => true])->save();

        // Without legal review, revenue share can't be switched on.
        $this->actingAs($this->principal)->put(self::APP.'/agency/network/earnings/settings', ['referral_fees' => ['buyer' => 10, 'seller' => 20, 'landlord' => 15],
            'network_share_percent' => 20, 'recruitment_enabled' => true, 'recruitment_levels' => [10], 'recruitment_months' => 36, 'payout_mode' => 'approve',
            'payout_frequency' => 'monthly', 'payout_min' => 50])->assertSessionHasErrors('legal_review');
        $this->actingAs($this->principal)->put(self::APP.'/agency/network/earnings/settings', ['referral_fees' => ['buyer' => 10, 'seller' => 20, 'landlord' => 15],
            'network_share_percent' => 20, 'recruitment_enabled' => true, 'recruitment_levels' => [60, 50], 'recruitment_months' => 36, 'payout_mode' => 'approve',
            'payout_frequency' => 'monthly', 'payout_min' => 50, 'legal_review' => true])->assertSessionHasErrors('recruitment_levels'); // more than the whole cut
        $this->rules();

        // Alex referred the vendor to Cy.
        $deal = PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $cy->id, 'name' => 'Vendor', 'address' => '1 Test St', 'source' => 'referral',
            'stage' => 'sold', 'expected_price' => 1000000, 'commission_percent' => '2.00']);
        Referral::query()->create(['agency_id' => $this->agency->id, 'kind' => 'seller', 'referrer_member_id' => $this->member($alex)->id, 'receiver_user_id' => $cy->id,
            'client_name' => 'Vendor', 'fee_percent' => 20, 'status' => 'accepted', 'deal_id' => $deal->id]);
        app(Pipeline::class)->move($deal, 'settled', null);
        app(Pipeline::class)->move($deal, 'settled', null); // nothing twice

        // Commission $20,000. Referral: 20% = $4,000 to Alex. Network cut 20% = $4,000; Bea (level 1) 10% = $400 + GST; Alex (level 2) 5% = $200.
        $rows = Earning::query()->orderBy('kind')->orderBy('level')->get()->map(fn (Earning $e) => [$e->kind, $e->level, $e->payee_name, $e->amount_cents, $e->gst_cents])->all();
        $this->assertSame([
            ['recruitment', 1, 'Bea Broker', 40000, 4000],
            ['recruitment', 2, 'Alex Agent', 20000, 0],
            ['referral', 0, 'Alex Agent', 400000, 0],
        ], $rows);
        $this->assertSame('converted', Referral::query()->sole()->status);
        Notification::assertSentTo($bea, NetworkNotice::class, fn (NetworkNotice $n) => $n->kind === 'earned');

        // Caps, levels switched off, and agents who joined too long ago.
        $this->rules(['recruitment_cap' => 300, 'recruitment_levels' => [10]]);
        $this->settle($cy);
        $this->assertSame(0, (int) Earning::query()->where('payee_name', 'Bea Broker')->where('deal_id', '!=', $deal->id)->sum('amount_cents')); // already at her $300 cap... she earned $400
        $this->member($cy)->forceFill(['joined_at' => now()->subYears(4)])->save();
        $this->rules(['recruitment_cap' => null]);
        $this->settle($cy);
        $this->assertSame(3, Earning::query()->count());

        $this->actingAs($bea)->get(self::APP.'/agent/referrals')->assertInertia(fn (AssertableInertia $page) => $page->where('totals.pending', 44000)->where('disclosure.levels', 2));
    }

    public function test_payout_runs_are_approved_paid_by_the_network_and_sent_to_each_agent(): void
    {
        $this->rules(['recruitment_enabled' => false, 'recruitment_levels' => []]);
        $alex = $this->activeAgent('Alex Agent');
        $bea = $this->activeAgent('Bea Broker');
        $this->member($alex)->forceFill(['payout_account_id' => 'acct_alex', 'payout_account_ready' => true])->save();
        $this->member($bea)->forceFill(['payout_account_id' => 'acct_bea', 'payout_account_ready' => true])->save();
        foreach ([[$alex, 30000], [$alex, 20000], [$bea, 1000]] as [$who, $cents]) {
            Earning::query()->create(['agency_id' => $this->agency->id, 'kind' => 'referral', 'member_id' => $this->member($who)->id, 'payee_name' => $who->name,
                'payee_email' => $who->email, 'base_cents' => $cents * 5, 'percent' => 20, 'amount_cents' => $cents, 'status' => 'pending', 'earned_at' => now()]);
        }
        Http::fake([
            'api.stripe.com/v1/checkout/sessions/cs_run' => Http::response(['id' => 'cs_run', 'payment_status' => 'paid', 'metadata' => ['network_payout_run_id' => (string) (PayoutRun::query()->max('id') ?? 0)]]),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_run', 'url' => 'https://checkout.stripe.test/run']),
            'api.stripe.com/v1/transfers' => Http::response(['id' => 'tr_1']),
        ]);

        $this->actingAs($this->principal)->post(self::APP.'/agency/network/payouts', ['method' => 'stripe'])->assertSessionHas('status');
        $run = PayoutRun::query()->sole();
        $this->assertSame(['draft', 50000, 2], [$run->status, $run->total_cents, $run->count]); // Bea's $10 is under the $50 minimum
        $this->actingAs($this->principal)->post(self::APP."/agency/network/payouts/{$run->id}/pay")->assertStatus(422); // approve first
        $this->actingAs($this->principal)->post(self::APP."/agency/network/payouts/{$run->id}/approve")->assertSessionHasNoErrors();
        $this->actingAs($this->principal)->post(self::APP."/agency/network/payouts/{$run->id}/pay")->assertRedirect('https://checkout.stripe.test/run');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.stripe.com/v1/checkout/sessions' && $r['line_items'][0]['price_data']['unit_amount'] === 50000 && $r->header('Stripe-Account') === []);

        // The webhook, as Stripe would send it.
        app(Payouts::class)->funded(['id' => 'cs_run', 'payment_status' => 'paid', 'metadata' => ['network_payout_run_id' => (string) $run->id]]);
        $this->assertSame('paid', $run->refresh()->status);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.stripe.com/v1/transfers' && $r['destination'] === 'acct_alex' && $r['amount'] === 50000);
        $this->assertSame(2, Earning::query()->where('status', 'paid')->count());
        Notification::assertSentTo($alex, NetworkNotice::class, fn (NetworkNotice $n) => $n->kind === 'paid');
        $this->actingAs($this->principal)->get(self::APP."/agency/network/payouts/{$run->id}/done")->assertRedirect('/agency/network/earnings');
    }

    public function test_networks_that_pay_from_their_bank_get_an_aba_file(): void
    {
        $this->rules(['recruitment_enabled' => false, 'recruitment_levels' => [], 'payout_mode' => 'auto',
            'aba' => ['user_id' => '123456', 'bank' => 'cba', 'user_name' => 'Harbour Network', 'bsb' => '062-000', 'account' => '12345678', 'account_name' => 'Harbour Net']]);
        $alex = $this->activeAgent('Alex Agent');
        $this->actingAs($alex)->post(self::APP.'/agent/referral-payouts/bank', ['bsb' => '082-001', 'account' => '987654321', 'name' => 'Alex Agent', 'gst_registered' => true])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('987654321', (string) DB::table('network_members')->where('user_id', $alex->id)->value('bank_details')); // encrypted
        Earning::query()->create(['agency_id' => $this->agency->id, 'kind' => 'referral', 'member_id' => $this->member($alex)->id, 'payee_name' => 'Alex Agent',
            'base_cents' => 500000, 'percent' => 20, 'amount_cents' => 100000, 'gst_cents' => 10000, 'status' => 'pending', 'earned_at' => now()]);

        $this->actingAs($this->principal)->post(self::APP.'/agency/network/payouts', ['method' => 'aba'])->assertSessionHas('status');
        $run = PayoutRun::query()->sole();
        $this->assertSame('approved', $run->status); // automatic approval
        $file = $this->actingAs($this->principal)->get(self::APP."/agency/network/payouts/{$run->id}/aba")->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="payout-run-'.$run->id.'.aba"')->getContent();
        $lines = array_values(array_filter(explode("\r\n", (string) $file)));
        $this->assertCount(3, $lines);
        foreach ($lines as $line) {
            $this->assertSame(120, strlen($line));
        }
        $this->assertStringStartsWith('1082-001', $lines[1]);
        $this->assertStringContainsString('0000110000ALEX AGENT', $lines[1]); // $1,100 including GST
        $this->assertStringStartsWith('7999-999', $lines[2]);
        $this->actingAs($this->principal)->post(self::APP."/agency/network/payouts/{$run->id}/paid")->assertSessionHas('status');
        $this->assertSame('paid', Earning::query()->sole()->status);
    }

    public function test_agents_set_up_stripe_payouts_and_new_agents_join_through_a_members_link(): void
    {
        $alex = $this->activeAgent('Alex Agent');
        Http::fake([
            'api.stripe.com/v1/accounts/acct_x' => Http::response(['id' => 'acct_x', 'payouts_enabled' => true, 'capabilities' => ['transfers' => 'active']]),
            'api.stripe.com/v1/accounts' => Http::response(['id' => 'acct_x']),
            'api.stripe.com/v1/account_links' => Http::response(['url' => 'https://connect.stripe.test/onboard']),
        ]);
        $this->actingAs($alex)->post(self::APP.'/agent/referral-payouts/stripe')->assertRedirect('https://connect.stripe.test/onboard');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.stripe.com/v1/accounts' && $r['type'] === 'express');
        $this->actingAs($alex)->get(self::APP.'/agent/referral-payouts/return')->assertRedirect('/agent/referrals');
        $this->assertTrue($this->member($alex)->payout_account_ready);

        $link = '';
        $this->actingAs($alex)->get(self::APP.'/agent/referrals')->assertInertia(function (AssertableInertia $page) use (&$link) {
            $link = (string) $page->toArray()['props']['join_link'];
        });
        $this->assertStringContainsString(self::SITE.'/join-our-network?ref=', $link);
        $code = substr($link, strpos($link, 'ref=') + 4);
        auth()->logout();
        $this->get(self::SITE.'/join-our-network?ref='.$code)->assertInertia(fn (AssertableInertia $page) => $page->where('ref', $code));
        $this->post(self::SITE.'/join-our-network', ['membership_type_id' => $this->memberType->id, 'name' => 'Dee Newbie', 'email' => 'dee@example.test', 'mobile' => '0400 222 333',
            'state' => 'NSW', 'licence_basis' => 'own', 'licence_kind' => 'Class 2 licence', 'licence_number' => '2099', 'licence_expires_at' => now()->addYear()->toDateString(),
            'agree' => true, 'ref' => $code])->assertSessionHasNoErrors();
        $this->assertSame($this->member($alex)->id, NetworkMember::query()->where('email', 'dee@example.test')->sole()->sponsor_member_id);
    }
}
