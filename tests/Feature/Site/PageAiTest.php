<?php

namespace Tests\Feature\Site;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Site\Ai\PageAi;
use App\Domain\Site\Models\SitePage;
use App\Domain\Site\SiteBuilder;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 30.6: AI draft, rewrite and review of website pages; only legal items block publishing. */
class PageAiTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private SitePage $page;

    private FakeAiClient $ai;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'ai.driver' => 'none', 'ai.site_monthly_limit' => 3]);
        $this->ai = new FakeAiClient;
        $this->app->instance(AiClient::class, $this->ai);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'status' => AgencyStatus::Active, 'licence_number' => '12345']);
        $storefront = Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour Realty', 'slug' => 'harbour']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->page = app(SiteBuilder::class)->create(SiteBuilder::forStorefront($storefront), 'Our story', 'our-story', $this->principal);
    }

    private function url(string $path = ''): string
    {
        return "/agency/website-builder/pages/{$this->page->id}{$path}";
    }

    public function test_a_draft_comes_back_cleaned_and_never_published(): void
    {
        $this->ai->push(json_encode(['sections' => [
            ['type' => 'hero', 'data' => ['heading' => 'Harbour Realty, family-run', 'text' => 'We sell homes in Manly.', 'primary_href' => 'javascript:alert(1)', 'style' => 'centered']],
            ['type' => 'not_a_type', 'data' => []],
            ['type' => 'cta', 'data' => ['heading' => '']], // a required heading is missing: dropped
            ['type' => 'team', 'data' => ['heading' => 'Meet us']],
        ]]) ?: '');

        $this->actingAs($this->principal)->get($this->url())->assertInertia(fn (AssertableInertia $p) => $p
            ->where('ai.available', true)->where('ai.allowance', 3)->where('ai.used', 0)->has('ai.pageTypes.about'));

        $reply = $this->actingAs($this->principal)->postJson($this->url('/ai/draft'), ['page_type' => 'about', 'notes' => 'Family-run, Manly.'])->assertOk()->json();

        $this->assertSame(['hero', 'team'], array_column($reply['sections'], 'type'));
        $this->assertSame('', $reply['sections'][0]['data']['primary_href']);
        $this->assertSame(1, $reply['used']);
        $this->assertNull($this->page->refresh()->published);
        $this->assertStringContainsString('Family-run, Manly.', $this->ai->calls[0]['content'][0]['text']);
        $this->assertStringContainsString('Harbour Realty', $this->ai->calls[0]['content'][0]['text']);
        $this->assertStringContainsString('Never invent numbers', $this->ai->calls[0]['system']);
        $this->assertSame(1, DB::table('site_ai_uses')->where('agency_id', $this->agency->id)->where('kind', 'draft')->count());
    }

    public function test_rewrites_stay_within_the_limit_and_the_allowance_is_enforced(): void
    {
        $this->ai->push('{"text": "'.str_repeat('a', 200).'"}')->push('{"text": "Short."}')->push('{"text": "Third."}');

        $this->actingAs($this->principal)->postJson($this->url('/ai/rewrite'), ['text' => 'A long sentence about our agency.', 'how' => 'shorter', 'max' => 120])
            ->assertOk()->assertJsonPath('text', str_repeat('a', 120));
        $this->actingAs($this->principal)->postJson($this->url('/ai/rewrite'), ['text' => 'Another sentence here.', 'how' => 'friendlier', 'max' => 120])->assertOk();
        $this->actingAs($this->principal)->postJson($this->url('/ai/rewrite'), ['text' => 'And a third one here.', 'how' => 'plainer', 'max' => 120])->assertOk();
        $this->actingAs($this->principal)->postJson($this->url('/ai/rewrite'), ['text' => 'One too many requests.', 'how' => 'plainer', 'max' => 120])
            ->assertStatus(422)->assertJsonPath('errors.ai.0', "You have used this month's AI allowance for your website. It resets on the 1st, or AI credits can pay for more.");
        $this->assertCount(3, $this->ai->calls);
    }

    public function test_the_review_mixes_plain_checks_with_ai_findings_for_real_fields_only(): void
    {
        $this->ai->push(json_encode(['findings' => [
            ['section' => 'hero-1', 'field' => 'heading', 'message' => 'Spelling: "smater".', 'suggestion' => 'Sell smarter'],
            ['section' => 'ghost', 'field' => 'heading', 'message' => 'Not on this page.', 'suggestion' => 'x'],
        ]]) ?: '');
        $sections = [
            ['id' => 'hero-1', 'type' => 'hero', 'data' => ['heading' => 'Sell smater', 'text' => 'The best agents, perfect for families.', 'primary_label' => 'Click here', 'primary_href' => '']],
        ];

        $findings = $this->actingAs($this->principal)->postJson($this->url('/review'), ['sections' => $sections, 'ai' => true])->assertOk()->json('findings');

        $ids = array_column($findings, 'id');
        $this->assertContains('words-hero-1-text-claims', $ids);
        $this->assertContains('words-hero-1-text-who', $ids);
        $this->assertContains('label-hero-1-primary_label', $ids);
        $this->assertContains('link-hero-1-primary_label', $ids);
        $ai = array_values(array_filter($findings, fn ($f) => str_starts_with($f['id'], 'ai-')));
        $this->assertCount(1, $ai);
        $this->assertSame('Sell smarter', $ai[0]['suggestion']);
        $this->assertSame([], array_filter($findings, fn ($f) => $f['severity'] === 'block'));

        // Without the AI, nothing is sent to it and nothing is counted.
        $this->actingAs($this->principal)->postJson($this->url('/review'), ['sections' => $sections, 'ai' => false])->assertOk();
        $this->assertCount(1, $this->ai->calls);
    }

    /** A form's Send button and the featured home's button take no link (Wes demo guide, 20 Dec 2026). */
    public function test_buttons_without_a_link_field_are_not_flagged(): void
    {
        $sections = [
            ['id' => 'form-1', 'type' => 'contact_form', 'data' => ['heading' => 'Get in touch', 'button_label' => 'Send']],
            ['id' => 'home-1', 'type' => 'featured_listing', 'data' => ['heading' => 'Featured home', 'button_label' => 'View this home']],
            ['id' => 'cta-1', 'type' => 'cta', 'data' => ['heading' => 'Ready?', 'button_label' => 'Start', 'button_href' => '']],
        ];
        $ids = array_column($this->actingAs($this->principal)->postJson($this->url('/review'), ['sections' => $sections, 'ai' => false])->assertOk()->json('findings'), 'id');
        $this->assertNotContains('link-form-1-button_label', $ids);
        $this->assertNotContains('link-home-1-button_label', $ids);
        $this->assertContains('link-cta-1-button_label', $ids);
    }

    public function test_an_agency_without_a_licence_number_cannot_publish(): void
    {
        $this->agency->forceFill(['licence_number' => null])->save();

        $this->actingAs($this->principal)->postJson($this->url('/review'), ['sections' => [], 'ai' => false])->assertOk()
            ->assertJsonPath('findings.0.id', 'legal-licence')->assertJsonPath('findings.0.severity', 'block');
        $this->actingAs($this->principal)->put($this->url(), ['title' => 'Our story', 'sections' => [], 'publish' => true])->assertSessionHasErrors(['publish']);
        $this->assertNull($this->page->refresh()->published);

        $this->agency->forceFill(['licence_number' => '12345'])->save();
        $this->actingAs($this->principal)->put($this->url(), ['title' => 'Our story', 'sections' => [], 'publish' => true])->assertSessionHas('status', 'page-published');
    }

    public function test_the_claude_api_or_bedrock_in_australia_runs_page_ai(): void
    {
        $ai = app(PageAi::class);
        config(['ai.driver' => 'anthropic']);
        $this->assertTrue($ai->available()); // the owner's choice: Claude API keys directly
        config(['ai.driver' => 'bedrock', 'ai.bedrock.region' => 'us-east-1']);
        $this->assertFalse($ai->available());
        config(['ai.bedrock.region' => 'ap-southeast-2']);
        $this->assertTrue($ai->available());

        config(['ai.bedrock.region' => 'us-east-1']);
        $this->actingAs($this->principal)->postJson($this->url('/ai/rewrite'), ['text' => 'Some text to rewrite.', 'how' => 'shorter', 'max' => 120])
            ->assertStatus(422)->assertJsonPath('errors.ai.0', 'AI writing is not switched on for this site.');
        $this->assertCount(0, $this->ai->calls);
    }

    public function test_other_agencies_cannot_use_this_page(): void
    {
        $other = User::factory()->memberOf(Agency::factory()->create(), AgencyRole::Principal)->create();
        Storefront::query()->create(['agency_id' => $other->agencies()->first()?->id, 'name' => 'Other', 'slug' => 'other']);

        $this->actingAs($other)->postJson($this->url('/ai/draft'), ['page_type' => 'about'])->assertNotFound();
    }
}
