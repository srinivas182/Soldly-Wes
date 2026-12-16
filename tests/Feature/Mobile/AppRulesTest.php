<?php

namespace Tests\Feature\Mobile;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Mobile\AppLinks;
use App\Domain\Shared\Settings\Settings;
use App\Http\Middleware\PurchasesOnTheWebsite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sprint 15B.3: links open the app; nothing is bought inside it. */
class AppRulesTest extends TestCase
{
    use RefreshDatabase;

    private const APP_UA = 'Mozilla/5.0 (Linux; Android 15; Pixel 9) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36 SoldlyApp/1';

    public function test_purchase_routes_are_recognised(): void
    {
        foreach (['seller.checkout', 'packages.store', 'agency.billing.checkout', 'agency.billing.plan', 'agency.ai-credits.top-up', 'agent.campaigns.letterbox', 'agent.listings.sre-order', 'sre-payments.pay'] as $name) {
            $this->assertTrue(PurchasesOnTheWebsite::isPurchase($name), $name);
        }
        foreach (['agency.listings.media.order', 'seller.quote', 'agency.packages.store', null] as $name) {
            $this->assertFalse(PurchasesOnTheWebsite::isPurchase($name), (string) $name);
        }
    }

    public function test_buying_in_the_app_goes_back_with_a_note_and_the_website_is_unchanged(): void
    {
        $agency = Agency::factory()->create();
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        $this->actingAs($principal);

        $this->withHeader('User-Agent', self::APP_UA)->from('/agency/ai-credits')->post('/agency/ai-credits/top-up')
            ->assertRedirect('/agency/ai-credits')->assertSessionHas('status', fn (string $s) => str_contains($s, 'aren’t made in the app') && ! str_contains($s, 'http'));
        $this->withHeader('User-Agent', self::APP_UA)->postJson('/agency/ai-credits/top-up')->assertForbidden();

        // On the website the request reaches the page's own rules (no billing set up here).
        $this->withHeader('User-Agent', 'Mozilla/5.0 Safari')->from('/agency/ai-credits')->post('/agency/ai-credits/top-up')
            ->assertSessionHasErrors('topup');
    }

    public function test_link_files_appear_once_set_up(): void
    {
        $this->get('/.well-known/assetlinks.json')->assertNotFound();
        $this->get('/.well-known/apple-app-site-association')->assertNotFound();

        $fp = implode(':', array_fill(0, 32, 'AB'));
        $settings = app(Settings::class);
        $settings->set(AppLinks::APP_ID, 'au.com.soldly.app');
        $settings->set(AppLinks::ANDROID_FINGERPRINTS, strtolower($fp).', not-a-print');
        $settings->set(AppLinks::APPLE_TEAM_ID, 'ab12cd34ef');

        $this->get('/.well-known/assetlinks.json')->assertOk()
            ->assertJsonPath('0.target.package_name', 'au.com.soldly.app')
            ->assertJsonPath('0.target.sha256_cert_fingerprints', [$fp]);
        $apple = $this->get('/.well-known/apple-app-site-association')->assertOk()->assertHeader('Content-Type', 'application/json');
        $apple->assertJsonPath('applinks.details.0.appIDs', ['AB12CD34EF.au.com.soldly.app']);
        $this->assertContains(['/' => '/sre-payments/*', 'exclude' => true], $apple->json('applinks.details.0.components'));
        $this->get('/apple-app-site-association')->assertOk();
    }
}
