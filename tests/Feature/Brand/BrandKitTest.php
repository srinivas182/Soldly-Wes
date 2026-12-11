<?php

namespace Tests\Feature\Brand;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Agency\Models\Office;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Brand\BrandedMail;
use App\Domain\Brand\BrandKits;
use App\Domain\Brand\Fonts;
use App\Domain\Brand\Models\BrandKit;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Jobs\RegenerateMarketingAssets;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Templates\BrochureRenderer;
use App\Domain\Marketing\Templates\MarketingData;
use App\Domain\Marketing\Templates\PdfDocument;
use App\Domain\Marketing\Templates\SignRenderer;
use App\Domain\Marketing\Templates\TrueTypeFont;
use App\Domain\Marketplace\VendorReports;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class BrandKitTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private Storefront $storefront;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        Storage::fake('public');
        Storage::fake('local');
        Notification::fake();
        $this->seed(AgencyPlanSeeder::class);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->agency = $this->agency('pro');
        $this->storefront = Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour Realty', 'slug' => 'harbour', 'primary_color' => '#123456']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Pat Principal']);
    }

    private function agency(string $plan): Agency
    {
        $agency = Agency::factory()->create(['name' => 'Harbour Realty', 'legal_name' => 'Harbour Realty Pty Ltd', 'licence_number' => '123456', 'licence_state' => 'NSW', 'status' => AgencyStatus::Active]);
        AgencySubscription::query()->create(['agency_id' => $agency->id, 'agency_plan_id' => AgencyPlan::query()->where('slug', $plan)->value('id'), 'interval' => BillingInterval::Month, 'status' => SubscriptionStatus::Active]);

        return $agency;
    }

    private function image(int $w, int $h, string $name = 'logo.png'): UploadedFile
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, 0xFFFFFF);
        ob_start();
        imagepng($im);

        return UploadedFile::fake()->createWithContent($name, (string) ob_get_clean());
    }

    /**
     * @return array<string, mixed>
     */
    private function kit(array $overrides = []): array
    {
        return [
            'colours' => ['primary' => '#0B3D2E', 'secondary' => '#F2E8D5', 'accent' => '#E07A1F'],
            'heading_font' => 'poppins', 'body_font' => 'liberation-serif',
            'licensee_name' => 'Harbour Realty Pty Ltd', 'licence_number' => '10012345', 'abn' => '12345678901',
            'disclaimer' => 'Information is believed accurate but not guaranteed.',
            'tone' => 'warm, plain, local', 'avoid_words' => 'stunning, nestled',
            ...$overrides,
        ];
    }

    public function test_the_kit_starts_from_the_storefront_and_saving_it_brands_everything_and_remakes_live_pieces(): void
    {
        Queue::fake();
        $live = Listing::factory()->create(['agency_id' => $this->agency->id, 'status' => ListingStatus::Active, 'price_max' => null]);
        Listing::factory()->create(['agency_id' => $this->agency->id, 'status' => ListingStatus::Draft, 'price_max' => null]);

        $this->actingAs($this->principal)->get('/agency/marketing')->assertRedirect('/agency/marketing/brand');
        $this->actingAs($this->principal)->get('/agency/marketing/brand')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/marketing/brand')
            ->where('kit.colours.primary', '#123456')
            ->where('officesAllowed', false)
            ->has('fonts', count(Fonts::LIST))
            ->has('signatures', 1));

        $this->actingAs($this->principal)->post('/agency/marketing/brand', [...$this->kit(), 'logo' => $this->image(400, 120), 'logo_reversed' => $this->image(400, 120, 'white.png'), 'icon' => $this->image(200, 200, 'icon.png')])
            ->assertSessionHasNoErrors();

        $kit = BrandKit::query()->where('agency_id', $this->agency->id)->whereNull('office_id')->firstOrFail();
        $this->assertSame('#0B3D2E', $kit->colours['primary'] ?? null);
        $this->assertSame('123 456 789 01', $kit->abn);
        Storage::disk('public')->assertExists((string) $kit->logo_reversed_path);
        // Written through to the storefront, so the storefront and older pieces follow.
        $this->storefront->refresh();
        $this->assertSame('#0B3D2E', $this->storefront->primary_color);
        $this->assertSame($kit->logo_path, $this->storefront->logo_path);
        Queue::assertPushed(RegenerateMarketingAssets::class, 1);
        Queue::assertPushed(RegenerateMarketingAssets::class, fn (RegenerateMarketingAssets $job) => $job->listingId === $live->id);
        $this->assertDatabaseHas('outbox_events', ['event_type' => 'brand.updated', 'aggregate_id' => $this->agency->id]);

        $brand = app(BrandKits::class)->resolve($this->agency);
        $this->assertSame(['Harbour Realty Pty Ltd', 'Licence 10012345 (NSW)  ·  ABN 123 456 789 01'], $brand->legalLines());
        $this->assertStringContainsString('warm, plain, local', $brand->voice());

        // Pieces read the kit: fonts, legal lines, disclaimer, the reversed logo on colour.
        $data = app(MarketingData::class)->for($live);
        $this->assertSame(['heading' => 'poppins', 'body' => 'liberation-serif'], $data['brand']['fonts']);
        $this->assertContains('Harbour Realty Pty Ltd', $data['brand']['lines']);
        $this->assertSame('Information is believed accurate but not guaranteed.', $data['brand']['disclaimer']);
        $this->assertSame(Storage::disk('public')->get((string) $kit->logo_reversed_path), $data['brand']['logo']);

        // The storefront shows the kit's fonts.
        $this->assertSame('poppins', $this->storefront->toPublicArray()['fonts']['heading'] ?? null);

        // A storefront editor change keeps the kit in step.
        $this->storefront->forceFill(['primary_color' => '#AA0000'])->save();
        app(BrandKits::class)->syncFromStorefront($this->storefront);
        $this->assertSame('#AA0000', $kit->refresh()->colours['primary'] ?? null);
    }

    public function test_brochures_and_signboards_embed_the_brand_fonts(): void
    {
        BrandKit::query()->create(['agency_id' => $this->agency->id, 'colours' => ['primary' => '#0B3D2E'], 'heading_font' => 'poppins', 'body_font' => 'cardo']);
        $listing = Listing::factory()->create(['agency_id' => $this->agency->id, 'status' => ListingStatus::Active, 'price_max' => null]);
        $data = app(MarketingData::class)->for($listing);

        $brochure = app(BrochureRenderer::class)->render($data);
        $this->assertStringContainsString('/FontFile2', $brochure);
        $this->assertStringContainsString('/BaseFont /Poppins-Bold', $brochure);
        $this->assertStringContainsString('/BaseFont /Cardo', $brochure);
        $sign = app(SignRenderer::class)->render($data, (string) array_key_first(SignRenderer::SIZES), 'just_listed');
        $this->assertStringContainsString('/BaseFont /Poppins-Bold', $sign);

        // Without a kit choice, PDFs keep the standard Helvetica (no embedding).
        $plain = (new PdfDocument)->addPage(100, 100)->text(0, 0, 'Hi', 10)->output();
        $this->assertStringNotContainsString('/FontFile2', $plain);
    }

    public function test_truetype_fonts_are_read_for_embedding(): void
    {
        $font = TrueTypeFont::load(resource_path('fonts/brand/liberation-sans-Regular.ttf'));
        // Liberation Sans matches Helvetica's metrics: "A" is 667 and space 278.
        $this->assertSame(667, $font->widths[ord('A')]);
        $this->assertSame(278, $font->widths[32]);
        $this->assertFalse($font->serif);
        $this->assertTrue(TrueTypeFont::load(resource_path('fonts/brand/liberation-serif-Regular.ttf'))->serif);

        $pdf = (new PdfDocument)->useFonts($font, null);
        $pdf->addPage(200, 100)->text(10, 10, 'Héllo – €', 12);
        $this->assertEqualsWithDelta(($font->widths[ord('A')] * 2) * 12 / 1000, $pdf->width('AA', 12), 0.001);
        $out = $pdf->output();
        $this->assertStringContainsString('/Subtype /TrueType', $out);
        $this->assertStringContainsString('/Length1 '.strlen($font->data), $out);

        $this->expectException(\InvalidArgumentException::class);
        TrueTypeFont::parse('not a font');
    }

    public function test_network_offices_change_only_what_head_office_has_not_locked(): void
    {
        $network = $this->agency('network');
        Storefront::query()->create(['agency_id' => $network->id, 'name' => 'Coast Group', 'slug' => 'coast', 'primary_color' => '#112233']);
        $boss = User::factory()->memberOf($network, AgencyRole::Principal)->create();
        $office = Office::query()->create(['agency_id' => $network->id, 'name' => 'Manly']);

        $this->actingAs($boss)->post('/agency/marketing/brand', $this->kit(['locked' => ['logos', 'legal']]))->assertSessionHasNoErrors();
        $this->actingAs($boss)->get('/agency/marketing/brand?office='.$office->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('office.name', 'Manly')->where('kit.locked', ['logos', 'legal'])->where('officesAllowed', true));
        $this->actingAs($boss)->post('/agency/marketing/brand?office='.$office->id, [
            'colours' => ['primary' => '#7A1F3D'], 'licensee_name' => 'Rogue Pty Ltd', 'tagline' => 'Manly locals since 1990', 'logo' => $this->image(300, 100),
        ])->assertSessionHasNoErrors();

        $kits = app(BrandKits::class);
        $manly = $kits->resolve($network, $office->id);
        $this->assertSame('#7A1F3D', $manly->primary);
        $this->assertSame('Harbour Realty Pty Ltd', $manly->licensee, 'legal details are locked');
        $this->assertNull(BrandKit::query()->where('office_id', $office->id)->value('logo_path'), 'logos are locked');
        $this->assertSame('Manly locals since 1990', $manly->tagline);
        $this->assertSame('#0B3D2E', $kits->resolve($network)->primary, 'other offices keep the agency kit');

        $listing = Listing::factory()->create(['agency_id' => $network->id, 'office_id' => $office->id, 'status' => ListingStatus::Active, 'price_max' => null]);
        $this->assertSame('#7A1F3D', $kits->forListing($listing)->primary);

        // Office kits are a Network feature.
        $proOffice = Office::query()->create(['agency_id' => $this->agency->id, 'name' => 'Dee Why']);
        $this->actingAs($this->principal)->get('/agency/marketing/brand?office='.$proOffice->id)->assertForbidden();
        $this->assertSame('#123456', $kits->resolve($this->agency, $proOffice->id)->primary);
    }

    public function test_the_kit_checks_what_it_is_given(): void
    {
        $this->actingAs($this->principal)->post('/agency/marketing/brand', $this->kit(['colours' => ['primary' => 'red'], 'heading_font' => 'comic-sans', 'abn' => 'abc']))
            ->assertSessionHasErrors(['colours.primary', 'heading_font', 'abn']);
        $this->actingAs($this->principal)->post('/agency/marketing/brand', [...$this->kit(), 'icon' => $this->image(300, 100, 'wide.png')])
            ->assertSessionHasErrors('icon');
        $this->actingAs($this->principal)->post('/agency/marketing/brand', [...$this->kit(), 'logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg onload="alert(1)"/>')])
            ->assertSessionHasErrors('logo');

        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->get('/agency/marketing/brand')->assertForbidden();
        $this->actingAs($agent)->post('/agency/marketing/brand', $this->kit())->assertForbidden();
    }

    public function test_agents_brand_themselves_and_principals_approve_headshots_when_asked(): void
    {
        $this->actingAs($this->principal)->post('/agency/marketing/brand', [...$this->kit(), 'approve_headshots' => true])->assertSessionHasNoErrors();
        $sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam <b>Agent</b>', 'email' => 'sam@harbour.test']);

        $this->actingAs($sam)->get('/agent/brand')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agent/brand')->where('approveHeadshots', true)->where('brand.primary', '#0B3D2E'));
        $this->actingAs($sam)->post('/agent/brand', ['title' => 'Sales agent', 'phone' => '0400 111 222', 'tagline' => 'Your Seaview specialist', 'photo' => $this->image(400, 400, 'me.jpg')])
            ->assertSessionHasNoErrors();

        $profile = AgentProfile::query()->withoutGlobalScopes()->where('user_id', $sam->id)->firstOrFail();
        $this->assertNull($profile->photo_path);
        $this->assertNotNull($profile->pending_photo_path);
        $this->actingAs($this->principal)->get('/agency/marketing/brand')->assertInertia(fn (AssertableInertia $page) => $page->has('pendingPhotos', 1));
        $this->actingAs($this->principal)->post('/agency/marketing/brand/photos/'.$profile->id, ['approve' => true])->assertSessionHasNoErrors();
        $profile->refresh();
        $this->assertNotNull($profile->photo_path);
        $this->assertNull($profile->pending_photo_path);
        $this->assertNotNull($profile->photo_approved_at);

        // The signature is built from escaped values in the brand's colour.
        $this->actingAs($sam)->get('/agent/brand')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('signature', fn (string $html) => str_contains($html, 'Sam &lt;b&gt;Agent&lt;/b&gt;') && str_contains($html, '#0B3D2E') && str_contains($html, 'Your Seaview specialist') && ! str_contains($html, '<b>Agent')));

        // Another agency's principal can't decide this agency's headshots.
        $other = $this->agency('pro');
        $stranger = User::factory()->memberOf($other, AgencyRole::Principal)->create();
        $this->actingAs($stranger)->post('/agency/marketing/brand/photos/'.$profile->id, ['approve' => false])->assertNotFound();
    }

    public function test_owner_emails_carry_the_brand_and_ai_drafts_follow_its_voice(): void
    {
        $this->actingAs($this->principal)->post('/agency/marketing/brand', $this->kit())->assertSessionHasNoErrors();

        $html = (string) BrandedMail::for($this->agency)->subject('Your week')->greeting('Hi Olive,')->line('Twelve groups came through.')
            ->action('See your page', 'https://soldly.test/vendor/abc')->render();
        $this->assertStringContainsString('background:#0B3D2E', $html);
        $this->assertStringContainsString('Harbour Realty Pty Ltd', $html);
        $this->assertStringContainsString('Information is believed accurate but not guaranteed.', $html);
        $this->assertStringContainsString('Twelve groups came through.', $html);
        $this->assertStringContainsString('Brand Liberation Serif', html_entity_decode($html));
        $this->assertSame('Harbour Realty', BrandedMail::for($this->agency)->from[1] ?? null);

        $ai = new FakeAiClient;
        $ai->push('Twelve groups came through this week.');
        $this->app->instance(AiClient::class, $ai);
        $listing = Listing::factory()->create(['agency_id' => $this->agency->id, 'status' => ListingStatus::Active, 'listed_at' => now()->subDays(5), 'price_max' => null]);
        app(VendorReports::class)->draftNote($listing);
        $this->assertStringContainsString('Write in this tone: warm, plain, local.', $ai->calls[0]['system']);
        $this->assertStringContainsString('Never use these words: stunning, nestled.', $ai->calls[0]['system']);
    }

    public function test_brand_fonts_are_served_and_nothing_else_is(): void
    {
        $this->get('/brand-fonts/poppins-Bold.ttf')->assertOk()->assertHeader('Content-Type', 'font/ttf');
        $this->get('/brand-fonts/comic-Regular.ttf')->assertNotFound();
        $this->get('/brand-fonts/..%2F..%2F.env')->assertNotFound();
    }
}
