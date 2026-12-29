<?php

namespace Tests\Feature\Platform;

use App\Domain\Marketing\Models\AgencyPlan;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PlatformSiteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([AgencyPlanSeeder::class, SellerPackageSeeder::class]);
    }

    public function test_agency_page_shows_the_active_agency_plans_in_order(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('platform/home')
            ->has('plans', 3)
            ->where('plans.0.slug', 'starter')
            ->where('plans.0.monthly_price_cents', 14900)
            ->where('plans.1.slug', 'pro')
            ->where('plans.1.highlighted', true)
            ->where('plans.2.max_offices', null));
    }

    public function test_default_plans_are_priced_below_mantis_and_yearly_is_ten_months(): void
    {
        $starter = AgencyPlan::query()->where('slug', 'starter')->firstOrFail();
        $pro = AgencyPlan::query()->where('slug', 'pro')->firstOrFail();

        $this->assertLessThan(17500, $starter->monthly_price_cents);
        $this->assertLessThan(24500, $pro->monthly_price_cents);
        $this->assertSame($pro->monthly_price_cents * 10, $pro->yearly_price_cents);
        $this->assertSame(14, $pro->trial_days);
    }

    public function test_hidden_plans_are_not_shown(): void
    {
        AgencyPlan::query()->where('slug', 'network')->update(['active' => false]);

        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->has('plans', 2));
    }

    public function test_reseeding_keeps_admin_edits(): void
    {
        AgencyPlan::query()->where('slug', 'starter')->update(['monthly_price_cents' => 15900]);

        $this->seed(AgencyPlanSeeder::class);

        $this->assertSame(15900, AgencyPlan::query()->where('slug', 'starter')->value('monthly_price_cents'));
        $this->assertSame(3, AgencyPlan::query()->forAgencies()->count());
    }

    public function test_content_pages_render(): void
    {
        foreach (['/about' => 'platform/about', '/help' => 'platform/help', '/contact' => 'platform/contact'] as $url => $component) {
            $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component($component));
        }
    }

    public function test_legal_pages_show_the_draft_notice_until_reviewed(): void
    {
        foreach (['/privacy' => 'legal/privacy', '/terms' => 'legal/terms', '/collection-notice' => 'legal/collection-notice'] as $url => $component) {
            $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->component($component)
                ->where('legal.reviewed', false)
                ->has('contact.privacy_email'));
        }

        config(['soldly.legal.reviewed' => true, 'soldly.legal.entity_name' => 'SoldSolo Pty Ltd', 'soldly.legal.abn' => '12 345 678 901']);

        $this->get('/privacy')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('legal.reviewed', true)
            ->where('legal.entity_name', 'SoldSolo Pty Ltd')
            ->where('legal.abn', '12 345 678 901'));
    }

    /** Sprint 50.13: the privacy policy and collection notice name the AI and voice providers set up now, and where they run. */
    public function test_the_privacy_pages_say_where_ai_and_voice_are_processed(): void
    {
        config(['ai.driver' => 'anthropic', 'copilot.transcribe.driver' => 'auto', 'copilot.transcribe.openai.key' => 'sk-test',
            'copilot.transcribe.bucket' => 'voice-syd', 'copilot.transcribe.key' => 'AKIA']);
        $this->get('/privacy')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('processing.ai.name', 'Anthropic (Claude)')
            ->where('processing.ai.where', 'outside Australia, mainly in the United States')
            ->where('processing.voice.0.name', 'OpenAI')
            ->where('processing.voice.1.name', 'Amazon Transcribe')
            ->where('processing.countries', ['the United States']));
        $this->get('/collection-notice')->assertInertia(fn (AssertableInertia $page) => $page->where('processing.countries', ['the United States']));

        config(['ai.driver' => 'bedrock', 'copilot.transcribe.driver' => 'aws']);
        $this->get('/privacy')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('processing.ai.where', 'in Australia (Sydney and Melbourne)')
            ->where('processing.voice', [['name' => 'Amazon Transcribe', 'where' => 'in Australia (Sydney)', 'overseas' => false]])
            ->where('processing.countries', []));

        config(['ai.driver' => 'none', 'copilot.transcribe.driver' => 'none']);
        $this->get('/privacy')->assertInertia(fn (AssertableInertia $page) => $page->where('processing.ai', null)->where('processing.voice', []));
    }

    public function test_demo_page_knows_whether_a_trial_or_demo_was_asked_for(): void
    {
        $this->get('/demo')->assertInertia(fn (AssertableInertia $page) => $page->component('platform/demo')->where('intent', 'demo')->where('plan', null));
        $this->get('/demo?intent=trial&plan=pro')->assertInertia(fn (AssertableInertia $page) => $page->where('intent', 'trial')->where('plan', 'pro'));
        $this->get('/demo?intent=hack')->assertInertia(fn (AssertableInertia $page) => $page->where('intent', 'demo'));
    }

    public function test_turnstile_site_key_is_only_shared_when_bot_protection_is_configured(): void
    {
        config(['services.turnstile.site_key' => 'site-key', 'services.turnstile.secret_key' => null]);
        $this->get('/demo')->assertInertia(fn (AssertableInertia $page) => $page->where('turnstileSiteKey', null));

        config(['services.turnstile.secret_key' => 'secret']);
        $this->get('/demo')->assertInertia(fn (AssertableInertia $page) => $page->where('turnstileSiteKey', 'site-key'));
    }
}
