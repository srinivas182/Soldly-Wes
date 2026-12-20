<?php

namespace Tests\Feature\Fixes;

use App\Console\Commands\DemoAccounts;
use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\AgentTools\AgentTools;
use App\Domain\Ai\Bot\DemoCalendar;
use App\Domain\Billing\Promo\PromoCode;
use App\Domain\Billing\Promo\PromoCodes;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Sprint 48.14: fixes from the testers' end-to-end tracker (19 Dec 2026). */
class TesterReportTwoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.platform' => 'soldly.test', 'soldly.domains.storefront_base' => 'soldly.test']);
    }

    public function test_an_agent_opening_the_agency_home_goes_to_their_own_back_office(): void
    {
        $agency = Agency::factory()->create();
        $agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create();

        $this->actingAs($agent)->get('http://soldly.test/agency')->assertRedirect('/agent');
        // Every other agency page still says no.
        $this->actingAs($agent)->get('http://soldly.test/agency/billing')->assertForbidden();
    }

    public function test_an_empty_revenue_download_still_has_its_column_headings(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();

        $csv = (string) $this->actingAs($admin)->get('http://soldly.test/admin/revenue.csv?table=states&months=3')->assertOk()->getContent();
        $this->assertSame("name,cents\n", $csv);

        $agencies = (string) $this->actingAs($admin)->get('http://soldly.test/admin/revenue.csv?table=agencies&months=3')->getContent();
        $this->assertStringStartsWith('agency,listed,sold,paid_cents', $agencies);
    }

    public function test_the_price_card_drops_a_tool_switched_off_for_the_plan(): void
    {
        $features = ['Everything in Starter', 'Follow-up plans and newsletters', 'Paid ads for listings and agents', 'Up to 3 offices'];

        $this->assertSame($features, AgentTools::cardFeatures('pro', $features));

        app(Settings::class)->set('agent_tools.off_by_plan', ['pro' => ['ads']]);
        $this->assertSame(['Everything in Starter', 'Follow-up plans and newsletters', 'Up to 3 offices'], AgentTools::cardFeatures('pro', $features));
        $this->assertSame($features, AgentTools::cardFeatures('network', $features), 'Other plans keep theirs.');
    }

    public function test_the_website_assistant_is_told_the_demo_days_and_hours(): void
    {
        app(Settings::class)->set('demo.calendar', ['minutes' => 30, 'hours' => [1 => ['10:00', '16:00'], 2 => ['10:00', '16:00'], 3 => ['10:00', '16:00'], 4 => ['10:00', '16:00'], 5 => ['10:00', '16:00']]]);

        $sentence = app(DemoCalendar::class)->hoursSentence();

        $this->assertStringContainsString('Monday 10:00am to 4:00pm', $sentence);
        $this->assertStringContainsString('No demos on Saturday, Sunday.', $sentence);
    }

    public function test_the_demo_has_an_ended_promo_code_to_test_with(): void
    {
        config(['soldly.demo.enabled' => true]);
        $agency = Agency::factory()->create(['email' => 'hello@northbank.soldly.test']);
        $house = Storefront::query()->create(['agency_id' => null, 'is_house' => true, 'name' => 'Soldly Homes', 'slug' => 'homes']);
        $northbank = Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'Northbank', 'slug' => 'northbank']);

        // An earlier version filed Soldly's copy under the house storefront, where checkout never looks.
        PromoCode::query()->create(['storefront_id' => $house->id, 'code' => 'ENDED10', 'kind' => 'percent', 'amount' => 1000, 'expires_at' => now()->subDay()]);

        $this->artisan('soldly:demo:accounts')->expectsOutputToContain(DemoAccounts::ENDED_PROMO)->assertSuccessful();
        $this->artisan('soldly:demo:accounts')->assertSuccessful(); // safe to run again

        // Soldly's own code has no storefront, like every code HQ makes (Wes demo guide, 20 Dec 2026).
        $this->assertFalse(PromoCode::query()->where('storefront_id', $house->id)->exists());
        $this->assertFalse(PromoCode::query()->whereNull('storefront_id')->where('code', 'ENDED10')->sole()->isUsable());
        $this->assertFalse(PromoCode::query()->where('storefront_id', $northbank->id)->where('code', 'ENDED10')->sole()->isUsable());

        // What a seller is told at checkout, on soldsolo.com.au and on the agency's storefront.
        foreach ([$house, $northbank] as $storefront) {
            try {
                app(PromoCodes::class)->find($storefront, 'ended10', ['essentials']);
                $this->fail('An ended code was accepted.');
            } catch (ValidationException $e) {
                $this->assertSame('That promo code has expired.', $e->errors()['promo_code'][0]);
            }
        }
    }
}
