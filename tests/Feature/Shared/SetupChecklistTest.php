<?php

namespace Tests\Feature\Shared;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\Office;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Checklist\ChecklistRegistry;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\Portal;
use App\Models\User;
use Database\Seeders\PortalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SetupChecklistTest extends TestCase
{
    use RefreshDatabase;

    public function test_agency_steps_tick_themselves_off_from_live_data(): void
    {
        $agency = Agency::factory()->pending()->create(['phone' => null]);
        $checklists = app(ChecklistRegistry::class);

        $result = $checklists->evaluate('agency_onboarding', $agency);
        // No subscription to pay (set up by the SoldSolo team): "Add a card" is left out, not ticked (Sprint 23.3).
        $this->assertSame(0, $result['completed']);
        $this->assertSame(7, $result['total']); // no Stripe step since agencies don't sell packages (Sprint 70.5)
        $this->assertNotContains('subscription', array_column($result['steps'], 'key'));
        $this->assertSame('profile', $result['nextStep']);

        $agency->update(['phone' => '07 5555 0100', 'status' => 'active']);
        $agency->forceFill(['licence_verified_at' => now()])->save();
        $storefront = Storefront::query()->create(['agency_id' => $agency->id, 'name' => $agency->name, 'slug' => $agency->slug, 'logo_path' => 'storefronts/logo.png']);
        $storefront->paymentAccount()->create(['stripe_account_id' => 'acct_1', 'status' => 'active', 'charges_enabled' => true]);
        Office::query()->create(['agency_id' => $agency->id, 'name' => 'Head office', 'is_head_office' => true]);
        User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $this->seed(PortalSeeder::class);
        AgencyPortalAccount::query()->create(['agency_id' => $agency->id, 'portal_id' => Portal::query()->firstOrFail()->id, 'status' => 'connected']);
        Listing::factory()->create(['agency_id' => $agency->id]);

        $result = $checklists->evaluate('agency_onboarding', $agency->refresh());
        $this->assertSame(7, $result['completed']);
        $this->assertSame(100, $result['percent']);
        $this->assertNull($result['nextStep']);
    }

    public function test_seller_steps(): void
    {
        $seller = User::factory()->create(['phone' => null]);

        $result = app(ChecklistRegistry::class)->evaluate('seller_onboarding', $seller);

        $this->assertSame(['email' => true, 'phone' => false, 'listing' => false, 'two_factor' => false], collect($result['steps'])->pluck('complete', 'key')->all());
        $this->assertSame('phone', $result['nextStep']);
        $this->assertSame(25, $result['percent']);
    }

    public function test_unknown_checklists_are_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(ChecklistRegistry::class)->evaluate('nope', User::factory()->create());
    }

    public function test_agency_and_seller_homes_show_their_checklists(): void
    {
        $agency = Agency::factory()->create();
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();

        $this->actingAs($principal)->get('/agency')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('checklist.name', 'agency_onboarding')
            ->has('checklist.steps', 7)); // no subscription: no "Add a card" step (Sprint 23.3)

        $seller = User::factory()->create();
        Listing::factory()->create(['seller_id' => $seller->id]);

        $this->actingAs($seller)->get('/seller')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('checklist.name', 'seller_onboarding')
            ->where('checklist.steps.2.complete', true));
    }
}
