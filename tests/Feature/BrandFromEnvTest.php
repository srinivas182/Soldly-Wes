<?php

namespace Tests\Feature;

use App\Domain\Billing\Partners\PartnerStatementReady;
use App\Domain\Developer\ApiReference;
use App\Domain\Marketing\Showcase\FeatureCatalogue;
use App\Domain\Marketplace\Models\HelpTask;
use App\Domain\Mcs\McsPartner;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 37.1: the name people read follows SOLDLY_BRAND_NAME and SOLDLY_BRAND_DOMAIN in .env. */
class BrandFromEnvTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.brand.name' => 'Acme Homes', 'soldly.brand.domain' => 'acme.com.au']);
        $this->seed(AgencyPlanSeeder::class);
    }

    public function test_pages_follow_the_brand(): void
    {
        $home = $this->get('http://localhost/')->assertOk();
        $home->assertSee('Acme Homes', false)->assertInertia(fn (AssertableInertia $page) => $page->where('brand.name', 'Acme Homes'));
        $this->assertStringNotContainsString('SoldSolo', (string) json_encode($home->viewData('page')['props']['areas']));

        $this->get('http://localhost/for-agencies')->assertSee('og:title" content="Acme Homes for agencies · Acme Homes', false);
        $this->get('http://localhost/move')->assertInertia(fn (AssertableInertia $page) => $page->component('platform/move'));
        $this->assertSame('Acme Homes', $this->get('/manifest.webmanifest')->json('name'));
    }

    public function test_fixed_text_emails_and_messages_follow_the_brand(): void
    {
        $this->assertStringContainsString('Run your own business on Acme Homes', (string) json_encode(FeatureCatalogue::areas('agents')));
        $this->assertSame('Being looked at by Acme Homes', (new HelpTask(['status' => 'disputed']))->statusLabel('seller'));

        $mail = (new PartnerStatementReady(['period' => '2027-03', 'gross_cents' => 0, 'application_fees_cents' => 0, 'refunds_cents' => 0, 'gst_cents' => 0,
            'stripe_fees_cents' => 0, 'net_cents' => 0, 'partners' => [], 'reconciliation' => ['stripe_available' => false, 'difference_cents' => null]], ''))->toMail(new User);
        $this->assertSame('Acme Homes partner statement for 2027-03', $mail->subject);

        $this->assertStringContainsString('built Acme Homes', (string) app(McsPartner::class)->settings()['about']);
        try {
            app(McsPartner::class)->saveCard(null, ['headline' => 'A CRM for agents', 'body' => 'We build a CRM.']);
            $this->fail('A card offering what the platform sells must be refused.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('what Acme Homes sells', (string) json_encode($e->errors()));
        }
    }

    public function test_the_api_reference_files_follow_the_brand(): void
    {
        foreach (['v1', 'v2'] as $v) {
            $yaml = (string) $this->get("/developers/openapi-{$v}.yaml")->assertOk()->assertHeader('Content-Type', 'application/yaml; charset=UTF-8')->getContent();
            $this->assertStringContainsString('Acme Homes Listings API', $yaml);
            $this->assertStringContainsString("https://acme.com.au/api/{$v}", $yaml);
            $this->assertStringNotContainsString('SoldSolo', $yaml);
        }
        $this->assertSame('Acme Homes Listings API', app(ApiReference::class)->load('v2')['title'] ?? null);
        $this->get('/developers/openapi-v3.yaml')->assertNotFound();
    }
}
