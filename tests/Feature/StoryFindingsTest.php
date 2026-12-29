<?php

namespace Tests\Feature;

use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Site\Templates\AgentTemplates;
use App\Domain\Site\Templates\TemplateLibrary;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 70.5: what the five end-to-end role stories found (29 Dec 2026). */
class StoryFindingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test']);
    }

    public function test_a_buyer_who_taps_save_signs_up_with_buyer_wording_not_start_your_listing(): void
    {
        Storefront::query()->create(['is_house' => true, 'name' => 'Soldly Homes', 'slug' => 'home']);
        $this->withSession(['url.intended' => 'http://homes.soldly.test/saved-homes/01abcdefghijklmnopqrstuvwx/save'])
            ->get('http://homes.soldly.test/register')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('storefront/start')->where('audience', 'buyer')
                ->where('consentText.marketing', config('consent.buyer_marketing.text')));
        $this->get('http://homes.soldly.test/register?for=buyer')->assertInertia(fn (AssertableInertia $page) => $page->where('audience', 'buyer'));
        $this->flushSession();
        $this->get('http://homes.soldly.test/register')->assertInertia(fn (AssertableInertia $page) => $page->where('audience', 'seller'));
    }

    public function test_agency_and_agent_website_designs_never_offer_private_sale_packages(): void
    {
        $text = json_encode([TemplateLibrary::all(), AgentTemplates::all()]);
        $this->assertStringNotContainsString('fixed-price package', (string) $text);
        $this->assertStringNotContainsString('Sell privately, with our help', (string) $text);
        $this->assertStringNotContainsString('private-sale package', (string) $text);
        $this->assertStringNotContainsString('"type":"pricing"', (string) $text);
    }

    public function test_a_solo_agent_publishes_their_own_listing_without_an_approver(): void
    {
        $plan = AgencyPlan::query()->where('slug', 'solo-pro')->firstOrFail();
        $agency = Agency::factory()->create();
        AgencySubscription::query()->create(['agency_id' => $agency->id, 'agency_plan_id' => $plan->id, 'status' => SubscriptionStatus::Trialing, 'interval' => BillingInterval::Month, 'trial_ends_at' => now()->addDays(14)]);
        $this->assertTrue($agency->refresh()->isSolo());
        $me = User::factory()->withTwoFactor()->create();
        $agency->memberships()->create(['user_id' => $me->id, 'role' => 'principal', 'status' => 'active', 'joined_at' => now()]);
        $listing = Listing::factory()->complete()->create(['agency_id' => $agency->id, 'lead_agent_id' => $me->id, 'status' => ListingStatus::Draft]);

        $this->actingAs($me)->post("/agency/listings/{$listing->public_id}/submit")
            ->assertSessionHas('status', 'Published. Your listing is live and on its way to the portals.');
        $this->assertSame(ListingStatus::Active, $listing->fresh()?->status);
    }
}
