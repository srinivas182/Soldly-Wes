<?php

namespace Tests\Feature\Sre;

use App\Domain\Ai\Bot\AskSoldly;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Sre\SreCosts;
use App\Domain\Sre\SrePartner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 43.1: socialrealestate.ai is always presented as a separate partner business. */
class SrePartnerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_without_details_sre_is_still_called_a_separate_business(): void
    {
        $this->assertSame('socialrealestate.ai is a separate business. SoldSolo is its marketing and listing partner.', SrePartner::disclosure());
        $this->assertStringContainsString('go to socialrealestate.ai through https://socialrealestate.ai.', SrePartner::supportLine());
    }

    public function test_hq_sets_sres_details_and_every_page_gets_them(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->put('/admin/integrations/sre', [
            'base_url' => 'https://socialrealestate.ai', 'client_id' => 'soldly', 'client_secret' => 'secret-123456', 'events_secret' => 'events-123456',
            'website' => 'https://socialrealestate.ai', 'legal_name' => 'Social Real Estate Pty Ltd', 'abn' => '12 345 678 901',
            'support_email' => 'help@socialrealestate.ai', 'logo_url' => 'https://socialrealestate.ai/logo.svg',
        ])->assertSessionHasNoErrors();

        $this->get('/')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('srePartner.legalName', 'Social Real Estate Pty Ltd')
            ->where('srePartner.supportEmail', 'help@socialrealestate.ai')
            ->where('srePartner.logo', 'https://socialrealestate.ai/logo.svg')
            ->where('srePartner.disclosure', 'socialrealestate.ai is run by Social Real Estate Pty Ltd (ABN 12 345 678 901), a separate business. SoldSolo is its marketing and listing partner.'));
    }

    public function test_unsafe_links_and_bad_emails_are_never_shown(): void
    {
        config(['sre.partner.website' => 'javascript:alert(1)', 'sre.partner.logo_url' => 'http://insecure.example/logo.png', 'sre.partner.support_email' => 'not an email']);
        $info = SrePartner::info();
        $this->assertSame(['https://socialrealestate.ai', null, null], [$info['website'], $info['logo'], $info['supportEmail']]);
    }

    public function test_sellers_invoices_say_sre_is_included_and_paid_by_soldly(): void
    {
        $costs = $this->partialMock(SreCosts::class, fn ($m) => $m->shouldReceive('perPackageCents')->andReturn(2000));
        $package = new SellerPackage(['includes_sre' => true, 'storefront_id' => null]);
        $lines = $costs->lines($package, 'Sell it yourself', 49900);
        $this->assertSame('Includes publishing to socialrealestate.ai (FlexSale, paid to SRE by SoldSolo)', $lines[1]['description']);
    }

    public function test_ask_soldly_knows_sre_is_a_separate_business_with_its_own_support(): void
    {
        config(['sre.partner.support_email' => 'help@socialrealestate.ai']);
        $facts = app(AskSoldly::class)->facts();
        $this->assertStringContainsString('socialrealestate.ai is a separate business.', $facts);
        $this->assertStringContainsString('but it is not part of SoldSolo', $facts);
        $this->assertStringContainsString('help@socialrealestate.ai', $facts);
    }
}
