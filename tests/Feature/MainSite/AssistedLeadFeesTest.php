<?php

namespace Tests\Feature\MainSite;

use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Leads\AssistedLeadFees;
use App\Domain\Leads\Models\AgentSetting;
use App\Domain\Leads\Models\AppraisalMatch;
use App\Domain\Leads\Models\AppraisalMatchAgent;
use App\Domain\Leads\Notifications\AppraisalMatchOffered;
use App\Domain\Seller\HqPrivateSelling;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Mockery\MockInterface;
use Tests\TestCase;

/** Sprint 70.1: paid assisted leads. First to accept pays HQ's fee and gets the seller alone; credits reopen the lead. */
class AssistedLeadFeesTest extends TestCase
{
    use RefreshDatabase;

    private const MAIN = 'http://localhost';

    private Suburb $manly;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test',
            'soldly.domains.platform' => 'localhost', 'soldly.legal.gst_registered' => true]);
        Notification::fake();
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->manly = Suburb::query()->create(['name' => 'Manly', 'postcode' => '2095', 'state' => 'NSW']);
    }

    private function agent(string $name, ?string $customer = null): User
    {
        $agency = Agency::factory()->create(['name' => "{$name} Realty", 'status' => AgencyStatus::Active, 'stripe_customer_id' => $customer]);
        Storefront::query()->create(['agency_id' => $agency->id, 'name' => "{$name} Realty", 'slug' => str($name)->slug()->toString()]);
        $user = User::factory()->create(['name' => $name]);
        $agency->memberships()->create(['user_id' => $user->id, 'role' => 'agent', 'status' => 'active', 'joined_at' => now()]);
        AgentProfile::query()->withoutGlobalScopes()->create(['agency_id' => $agency->id, 'user_id' => $user->id, 'slug' => str($name)->slug().'-'.$user->id, 'show_on_storefront' => true]);
        AgentSetting::query()->create(['agency_id' => $agency->id, 'user_id' => $user->id, 'working' => true])->suburbs()->attach($this->manly->id);

        return $user;
    }

    private function ask(): void
    {
        $this->post(self::MAIN.'/appraisal', ['name' => 'Kate Wilson', 'email' => 'kate@example.com', 'phone' => '0412 345 678', 'address' => '7 Elm Court',
            'suburb' => 'Manly NSW 2095', 'property_type' => 'house', 'timing' => 'now', 'consent' => '1']);
    }

    private function offer(User $u): AppraisalMatchAgent
    {
        return AppraisalMatchAgent::query()->where('user_id', $u->id)->sole();
    }

    public function test_the_first_to_accept_pays_the_fee_on_the_next_invoice_and_gets_the_seller_alone(): void
    {
        $this->mock(StripeClient::class, function (MockInterface $m): void {
            $m->shouldReceive('configured')->andReturn(true);
            $m->shouldReceive('post')->once()->withArgs(fn (string $path, array $data, ?string $account = null, ?string $key = null) => $path === '/v1/invoiceitems'
                && $data['customer'] === 'cus_sam' && $data['amount'] === 10890 && str_contains($data['description'], 'Kate Wilson, Manly') && str_starts_with((string) $key, 'soldly-lead-'))
                ->andReturn(['id' => 'ii_lead']);
        });
        $sam = $this->agent('Sam', 'cus_sam');
        $aisha = $this->agent('Aisha', 'cus_aisha');
        $this->ask();

        $this->actingAs($sam)->get(self::MAIN.'/agent/appraisal-requests')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('places', 1)->where('fee', '$108.90 including GST')->where('feePrice', '$108.90'));
        Notification::assertSentTo($sam, AppraisalMatchOffered::class, fn (AppraisalMatchOffered $n) => str_contains(implode(' ', $n->toMail($sam)->introLines), 'Nobody else gets the lead.'));

        $this->actingAs($sam)->post(self::MAIN."/agent/appraisal-requests/{$this->offer($sam)->id}/accept")->assertSessionHas('status', 'appraisal-accepted');
        $this->actingAs($aisha)->post(self::MAIN."/agent/appraisal-requests/{$this->offer($aisha)->id}/accept")->assertSessionHas('status', 'appraisal-taken');

        $this->assertSame('filled', AppraisalMatch::query()->sole()->status);
        $paid = $this->offer($sam);
        $this->assertSame(10890, $paid->fee_cents);
        $this->assertSame('charged', $paid->fee_status);
        $this->assertSame('ii_lead', $paid->stripe_invoice_item);
        $this->assertNull($this->offer($aisha)->fee_cents);
    }

    public function test_without_a_card_on_file_the_fee_waits_and_is_billed_later(): void
    {
        $this->mock(StripeClient::class, function (MockInterface $m): void {
            $m->shouldReceive('configured')->andReturn(true);
            $m->shouldReceive('post')->once()->andReturn(['id' => 'ii_later']);
        });
        $sam = $this->agent('Sam');
        $this->ask();
        $this->actingAs($sam)->post(self::MAIN."/agent/appraisal-requests/{$this->offer($sam)->id}/accept");
        $this->assertSame('due', $this->offer($sam)->fee_status);

        Agency::query()->whereKey($this->offer($sam)->agency_id)->update(['stripe_customer_id' => 'cus_sam']);
        $this->assertSame(1, app(AssistedLeadFees::class)->billDue());
        $this->assertSame('charged', $this->offer($sam)->fee_status);
    }

    public function test_an_agency_asks_for_the_fee_back_and_hq_credits_it_and_offers_the_seller_again(): void
    {
        $this->mock(StripeClient::class, function (MockInterface $m): void {
            $m->shouldReceive('configured')->andReturn(true);
            $m->shouldReceive('post')->once()->withArgs(fn (string $p, array $d) => $d['amount'] === 10890)->andReturn(['id' => 'ii_lead']);
            $m->shouldReceive('post')->once()->withArgs(fn (string $p, array $d, ?string $a = null, ?string $key = null) => $d['amount'] === -10890 && $key === 'soldly-lead-credit-'.AppraisalMatchAgent::query()->where('status', 'accepted')->value('id'))
                ->andReturn(['id' => 'ii_credit']);
        });
        $sam = $this->agent('Sam', 'cus_sam');
        $aisha = $this->agent('Aisha', 'cus_aisha');
        $this->ask();
        $this->actingAs($sam)->post(self::MAIN."/agent/appraisal-requests/{$this->offer($sam)->id}/accept");

        $this->actingAs($sam)->post(self::MAIN."/agent/appraisal-requests/{$this->offer($sam)->id}/credit", ['reason' => 'short'])->assertSessionHasErrors('reason');
        $this->actingAs($sam)->post(self::MAIN."/agent/appraisal-requests/{$this->offer($sam)->id}/credit", ['reason' => 'Called four times and emailed twice, no answer.'])
            ->assertSessionHas('status', 'credit-requested');
        $this->actingAs($sam)->post(self::MAIN."/agent/appraisal-requests/{$this->offer($sam)->id}/credit", ['reason' => 'Asking a second time, still nothing.'])
            ->assertSessionHas('status', 'credit-not-possible');
        $this->actingAs($aisha)->post(self::MAIN."/agent/appraisal-requests/{$this->offer($sam)->id}/credit", ['reason' => 'Not my lead to ask about.'])->assertForbidden();

        $this->assertSame(1, app(HqPrivateSelling::class)->overview()['counts']['credit_requests']);
        $support = User::factory()->withTwoFactor()->create(['platform_role' => PlatformRole::Support]);
        $this->actingAs($support)->get(self::MAIN.'/admin/private-selling/assisted')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canDecide', false)->where('credits.0.agency', 'Sam Realty')->where('credits.0.fee_cents', 10890));
        $this->actingAs($support)->post(self::MAIN."/admin/private-selling/assisted/credits/{$this->offer($sam)->id}", ['credit' => true])->assertForbidden();

        Notification::fake();
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->post(self::MAIN."/admin/private-selling/assisted/credits/{$this->offer($sam)->id}", ['credit' => true])->assertSessionHas('status');

        $released = $this->offer($sam);
        $this->assertSame('credited', $released->fee_status);
        $this->assertSame('credited', $released->credit_status);
        $this->assertSame('released', $released->status);
        $match = AppraisalMatch::query()->sole();
        $this->assertSame('open', $match->status);
        $this->assertSame(0, $match->accepted_count);
        $this->assertSame('offered', $this->offer($aisha)->status);
        Notification::assertSentTo($aisha, AppraisalMatchOffered::class);
        Notification::assertNotSentTo($sam, AppraisalMatchOffered::class);
        $this->actingAs($sam)->get(self::MAIN.'/agent/appraisal-requests')->assertInertia(fn (AssertableInertia $page) => $page->where('requests.0.status', 'credited'));
        $this->assertDatabaseHas('audit_logs', ['event' => 'assisted_leads.credited']);
    }

    public function test_hq_can_let_the_fee_stand(): void
    {
        $this->mock(StripeClient::class, function (MockInterface $m): void {
            $m->shouldReceive('configured')->andReturn(true);
            $m->shouldReceive('post')->once()->andReturn(['id' => 'ii_lead']);
        });
        $sam = $this->agent('Sam', 'cus_sam');
        $this->ask();
        $this->actingAs($sam)->post(self::MAIN."/agent/appraisal-requests/{$this->offer($sam)->id}/accept");
        $this->actingAs($sam)->post(self::MAIN."/agent/appraisal-requests/{$this->offer($sam)->id}/credit", ['reason' => 'Called four times, no answer.']);

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->post(self::MAIN."/admin/private-selling/assisted/credits/{$this->offer($sam)->id}", ['credit' => false]);
        $this->assertSame('refused', $this->offer($sam)->credit_status);
        $this->assertSame('charged', $this->offer($sam)->fee_status);
        $this->assertSame('filled', AppraisalMatch::query()->sole()->status);
    }

    public function test_hq_sets_the_fee_and_zero_keeps_leads_free_and_shared(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get(self::MAIN.'/admin/pricing')->assertInertia(fn (AssertableInertia $page) => $page->where('leadFee.fee_cents', 9900));
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->put(self::MAIN.'/admin/pricing/lead-fee', ['fee' => '149'])->assertSessionHas('status', 'lead-fee-saved');
        $this->assertSame(14900, app(AssistedLeadFees::class)->feeCents());
        $this->assertDatabaseHas('audit_logs', ['event' => 'assisted_leads.fee_changed']);

        app(Settings::class)->set(AssistedLeadFees::SETTING, 0);
        $this->assertSame(3, AppraisalMatch::places());
        $sam = $this->agent('Sam', 'cus_sam');
        $this->ask();
        $this->actingAs($sam)->post(self::MAIN."/agent/appraisal-requests/{$this->offer($sam)->id}/accept");
        $this->assertNull($this->offer($sam)->fee_cents);
        $this->assertSame('open', AppraisalMatch::query()->sole()->status);
    }
}
