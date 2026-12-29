<?php

namespace Tests\Feature\Seller;

use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Leads\Models\AgentSetting;
use App\Domain\Leads\Models\AppraisalMatch;
use App\Domain\Leads\Models\AppraisalMatchAgent;
use App\Domain\Leads\Notifications\AppraisalMatchOffered;
use App\Domain\Leads\Notifications\SellerChoseAnotherAgent;
use App\Domain\Listing\Models\Listing;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Mockery\MockInterface;
use Tests\TestCase;

/** Sprint 70.2: "Your agent" in the seller's back office and the one free switch (the next agent pays as usual). */
class YourAgentTest extends TestCase
{
    use RefreshDatabase;

    private const MAIN = 'http://localhost';

    private Suburb $manly;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.platform' => 'localhost']);
        Notification::fake();
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->manly = Suburb::query()->create(['name' => 'Manly', 'postcode' => '2095', 'state' => 'NSW']);
    }

    private function agent(string $name, string $phone): User
    {
        $agency = Agency::factory()->create(['name' => "{$name} Realty", 'status' => AgencyStatus::Active, 'stripe_customer_id' => 'cus_'.strtolower($name)]);
        Storefront::query()->create(['agency_id' => $agency->id, 'name' => "{$name} Realty", 'slug' => str($name)->slug()->toString()]);
        $user = User::factory()->create(['name' => $name]);
        $agency->memberships()->create(['user_id' => $user->id, 'role' => 'agent', 'status' => 'active', 'joined_at' => now()]);
        AgentProfile::query()->withoutGlobalScopes()->create(['agency_id' => $agency->id, 'user_id' => $user->id, 'slug' => str($name)->slug().'-'.$user->id, 'show_on_storefront' => true, 'phone' => $phone]);
        AgentSetting::query()->create(['agency_id' => $agency->id, 'user_id' => $user->id, 'working' => true])->suburbs()->attach($this->manly->id);

        return $user;
    }

    private function seller(): User
    {
        $seller = User::factory()->create(['name' => 'Kate Wilson', 'email' => 'kate@example.com']);
        Listing::factory()->create(['agency_id' => null, 'seller_id' => $seller->id]);

        return $seller;
    }

    public function test_the_seller_sees_who_their_agent_is_and_can_switch_once_free(): void
    {
        $this->mock(StripeClient::class, function (MockInterface $m): void {
            $m->shouldReceive('configured')->andReturn(true);
            $m->shouldReceive('post')->twice()->withArgs(fn (string $p, array $d) => $d['amount'] > 0)->andReturn(['id' => 'ii_lead']);
            $m->shouldReceive('post')->once()->withArgs(fn (string $p, array $d) => $d['amount'] < 0)->andReturn(['id' => 'ii_credit']);
        });
        $seller = $this->seller();
        $this->actingAs($seller)->get(self::MAIN.'/seller')->assertInertia(fn (AssertableInertia $page) => $page->where('agent', null)
            ->where('helpLinks.appraisal', rtrim((string) config('app.url'), '/').'/appraisal'));

        $sam = $this->agent('Sam', '0400 111 222');
        $aisha = $this->agent('Aisha', '0400 333 444');
        $this->post(self::MAIN.'/appraisal', ['name' => 'Kate Wilson', 'email' => 'kate@example.com', 'phone' => '0412 345 678', 'address' => '7 Elm Court',
            'suburb' => 'Manly NSW 2095', 'property_type' => 'house', 'timing' => 'now', 'consent' => '1']);
        $this->actingAs($seller)->get(self::MAIN.'/seller')->assertInertia(fn (AssertableInertia $page) => $page->where('agent.state', 'finding')->where('agent.suburb', 'Manly'));

        $offer = fn (User $u) => AppraisalMatchAgent::query()->where('user_id', $u->id)->sole();
        $this->actingAs($sam)->post(self::MAIN."/agent/appraisal-requests/{$offer($sam)->id}/accept");
        $this->actingAs($seller)->get(self::MAIN.'/seller')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('agent.state', 'connected')->where('agent.name', 'Sam')->where('agent.agency', 'Sam Realty')->where('agent.phone', '0400 111 222')->where('agent.canSwitch', true));

        Notification::fake();
        $this->actingAs($seller)->post(self::MAIN.'/seller/agent/switch', ['reason' => 'Never called back'])->assertSessionHas('status');
        $this->assertSame('switched', $offer($sam)->status);
        $this->assertSame('credited', $offer($sam)->fee_status);
        $this->assertSame('offered', $offer($aisha)->status);
        $this->assertNotNull(AppraisalMatch::query()->sole()->switched_at);
        Notification::assertSentTo($sam, SellerChoseAnotherAgent::class, fn (SellerChoseAnotherAgent $n) => $n->credited);
        Notification::assertSentTo($aisha, AppraisalMatchOffered::class);
        $this->assertDatabaseHas('audit_logs', ['event' => 'appraisal_match.switched']);

        $this->actingAs($aisha)->post(self::MAIN."/agent/appraisal-requests/{$offer($aisha)->id}/accept")->assertSessionHas('status', 'appraisal-accepted');
        $this->actingAs($seller)->get(self::MAIN.'/seller')->assertInertia(fn (AssertableInertia $page) => $page->where('agent.name', 'Aisha')->where('agent.canSwitch', false));
        $this->actingAs($seller)->post(self::MAIN.'/seller/agent/switch')->assertSessionHas('status', 'You’ve already switched agent once. Reply to any of our emails and we’ll help.');
        $this->assertSame('accepted', $offer($aisha)->status);
    }
}
