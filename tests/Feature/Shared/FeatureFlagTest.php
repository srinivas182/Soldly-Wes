<?php

namespace Tests\Feature\Shared;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Shared\Features\FeatureManager;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class FeatureFlagTest extends TestCase
{
    use RefreshDatabase;

    public function test_defaults_come_from_config_and_unknown_features_are_off(): void
    {
        config(['features.beta_tool' => ['enabled' => true]]);
        $features = app(FeatureManager::class);

        $this->assertTrue($features->enabled('beta_tool'));
        $this->assertFalse($features->enabled('portal_syndication'));
        $this->assertFalse($features->enabled('does_not_exist'));
    }

    public function test_platform_setting_overrides_the_config_default(): void
    {
        $features = app(FeatureManager::class);
        $features->sync();

        $features->setForPlatform('portal_syndication', true);

        $this->assertTrue($features->enabled('portal_syndication'));
    }

    public function test_agency_override_wins_for_that_agency_only(): void
    {
        [$pilot, $other] = Agency::factory()->count(2)->create();
        $features = app(FeatureManager::class);
        $features->sync();

        $features->setForAgency('offers_room', $pilot, true);

        $this->assertTrue($features->enabled('offers_room', $pilot));
        $this->assertFalse($features->enabled('offers_room', $other));
        $this->assertTrue(app(CurrentAgency::class)->actingAs($pilot, fn () => $features->enabled('offers_room')));

        $features->clearAgencyOverride('offers_room', $pilot);
        $this->assertFalse($features->enabled('offers_room', $pilot));
    }

    public function test_flags_for_the_current_agency_are_shared_with_the_frontend(): void
    {
        $agency = Agency::factory()->create();
        $user = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $features = app(FeatureManager::class);
        $features->sync();
        $features->setForAgency('ai_listing_studio', $agency, true);

        $this->actingAs($user)->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('features.ai_listing_studio', true)
            ->where('features.feed_api', false)
            ->where('currentAgency.id', $agency->id)
            ->where('currentAgency.role', 'agent'));
    }
}
