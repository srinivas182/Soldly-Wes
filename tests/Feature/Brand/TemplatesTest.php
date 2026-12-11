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
use App\Domain\Brand\Models\BrandKit;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Marketing\Jobs\RegenerateMarketingAssets;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Models\MarketingTemplate;
use App\Domain\Marketing\Templates\BrochureRenderer;
use App\Domain\Marketing\Templates\EmailLayoutRenderer;
use App\Domain\Marketing\Templates\Layout;
use App\Domain\Marketing\Templates\MarketingAssets;
use App\Domain\Marketing\Templates\MarketingData;
use App\Domain\Marketing\Templates\PrintCardRenderer;
use App\Domain\Marketing\Templates\SignRenderer;
use App\Domain\Marketing\Templates\SocialImageRenderer;
use App\Domain\Marketing\Templates\Templates;
use App\Domain\Marketing\Templates\WindowCardRenderer;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class TemplatesTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $sam;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.platform' => 'localhost']);
        Storage::fake('public');
        Storage::fake('local');
        Notification::fake();
        $this->seed(AgencyPlanSeeder::class);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->agency = $this->agency('pro');
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour Realty', 'slug' => 'harbour', 'primary_color' => '#0B3D2E']);
        BrandKit::query()->create(['agency_id' => $this->agency->id, 'colours' => ['primary' => '#0B3D2E', 'secondary' => '#F2E8D5', 'accent' => '#E07A1F'], 'heading_font' => 'poppins', 'licensee_name' => 'Harbour Realty Pty Ltd']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent', 'email' => 'sam@harbour.test']);
        AgentProfile::query()->withoutGlobalScopes()->create(['agency_id' => $this->agency->id, 'user_id' => $this->sam->id, 'slug' => 'sam', 'phone' => '0400 111 222', 'title' => 'Sales agent']);
    }

    private function agency(string $plan): Agency
    {
        $agency = Agency::factory()->create(['name' => 'Harbour Realty', 'licence_number' => '123456', 'licence_state' => 'NSW', 'status' => AgencyStatus::Active]);
        AgencySubscription::query()->create(['agency_id' => $agency->id, 'agency_plan_id' => AgencyPlan::query()->where('slug', $plan)->value('id'), 'interval' => BillingInterval::Month, 'status' => SubscriptionStatus::Active]);

        return $agency;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function listing(array $attributes = []): Listing
    {
        $listing = Listing::factory()->create([
            'agency_id' => $this->agency->id, 'seller_id' => null, 'lead_agent_id' => $this->sam->id, 'status' => ListingStatus::Active, 'listing_type' => ListingType::Sale,
            'category' => PropertyCategory::Residential, 'property_type' => 'house', 'street_number' => '12', 'street_name' => 'Harbour St',
            'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'display_street_address' => true, 'headline' => 'Sunny home near the beach',
            'description' => str_repeat('Timber floors and a north-facing deck. ', 40), 'bedrooms' => 3, 'bathrooms' => 2, 'car_spaces' => 1,
            'price_mode' => 'exact', 'price_min' => 1500000, 'price_max' => null, 'features' => ['dishwasher'], ...$attributes,
        ]);
        $store = app(MediaStore::class);
        foreach ([0x336699, 0x996633, 0x339966] as $i => $colour) {
            $im = imagecreatetruecolor(1600, 1200);
            imagefill($im, 0, 0, $colour);
            ob_start();
            imagejpeg($im);
            $path = "listings/{$listing->public_id}/p{$i}/large.jpg";
            $store->put($path, (string) ob_get_clean(), 'image/jpeg');
            ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => MediaType::Photo, 'path' => $path, 'variant_paths' => ['large' => $path], 'position' => $i + 1, 'is_hero' => $i === 0]);
        }

        return $listing;
    }

    private static function withoutDate(string $pdf): string
    {
        return (string) preg_replace('/\/CreationDate \(D:[0-9Z]+\)/', '', $pdf);
    }

    public function test_layouts_fill_in_defaults_and_refuse_what_a_template_cannot_change(): void
    {
        $d = Layout::defaults('brochure');
        $this->assertSame(['description', 'photos', 'features', 'floor_plan'], $d->slots);
        $this->assertTrue($d->isDefault());

        $l = Layout::fromArray('brochure', ['preset' => 'photo_led', 'slots' => ['features', 'description'], 'colours' => ['band' => 'accent'], 'text' => ['cta' => '  <b>Scan</b> me  ']]);
        $this->assertSame(['features', 'description'], $l->slots, 'order kept for ordered kinds');
        $this->assertSame('Scan me', $l->text('cta'), 'tags and extra spaces are removed');
        $this->assertSame(['#E07A1F', '#10241F'], $l->colour('band', ['colour' => '#0B3D2E', 'accent' => '#E07A1F']));
        $this->assertSame('#0B3D2E', $l->colour('band', ['colour' => '#0B3D2E'])[0], 'no accent in the kit: the main colour');

        $this->assertSame(['price', 'logo'], Layout::fromArray('social', ['slots' => ['logo', 'price']])->slots, 'unordered kinds keep their own order');

        foreach ([['preset' => 'poster'], ['slots' => ['script']], ['colours' => ['band' => '#FF0000']], ['text' => ['footer' => 'x']], ['text' => ['cta' => str_repeat('x', 121)]]] as $bad) {
            try {
                Layout::fromArray('brochure', $bad, strict: true);
                $this->fail('Expected a refusal for '.json_encode($bad));
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_todays_pieces_look_the_same_with_the_built_in_templates(): void
    {
        $data = app(MarketingData::class)->for($this->listing());
        foreach (array_keys(BrochureRenderer::LAYOUTS) as $preset) {
            $this->assertSame(self::withoutDate(app(BrochureRenderer::class)->render($data, $preset)),
                self::withoutDate(app(BrochureRenderer::class)->render($data, $preset, Layout::defaults('brochure', $preset))));
        }
        foreach (array_keys(SignRenderer::SIZES) as $size) {
            $this->assertSame(self::withoutDate(app(SignRenderer::class)->render($data, $size, 'just_listed')),
                self::withoutDate(app(SignRenderer::class)->render($data, $size, 'just_listed', app(Templates::class)->builtIn('sign')->options())));
        }
        $this->assertSame(md5(app(SocialImageRenderer::class)->render($data, 'square', 'just_listed')),
            md5(app(SocialImageRenderer::class)->render($data, 'square', 'just_listed', app(Templates::class)->builtIn('social')->options())));
    }

    public function test_new_pieces_are_print_ready_and_follow_their_layout(): void
    {
        $listing = $this->listing();
        $data = app(MarketingData::class)->for($listing);
        $this->assertSame('Sam Agent', $data['listing']['agent']['name'] ?? null);

        $card = app(WindowCardRenderer::class)->render($data, 'a3', 'just_listed');
        $this->assertStringContainsString('/TrimBox [8.5', $card);
        $this->assertStringContainsString('/BleedBox [0 0', $card);
        $this->assertStringContainsString('/BaseFont /Poppins-Bold', $card);
        $top = app(WindowCardRenderer::class)->render($data, 'a4', 'just_listed', Layout::fromArray('window_card', ['preset' => 'hero_top', 'slots' => ['features']]));
        $this->assertNotSame(self::withoutDate($card), self::withoutDate($top));

        $listed = app(PrintCardRenderer::class)->render($data, 'postcard', 'just_listed');
        $this->assertSame(2, substr_count($listed, '/Type /Page '), 'two sides');
        $sold = app(PrintCardRenderer::class)->render($data, 'dl_flyer', 'sold');
        $this->assertStringContainsString('estimate?from=just-sold', str_replace('\\', '', $sold), 'just sold links to the estimate');
        $this->assertStringNotContainsString('estimate?from=just-sold', str_replace('\\', '', $listed));

        $html = app(EmailLayoutRenderer::class)->render($listing, 'just_listed', Layout::fromArray('email', ['slots' => ['agent', 'price']]), 'Hi there', 'https://soldly.test/unsubscribe/abc');
        $this->assertStringContainsString('Sam Agent', $html);
        $this->assertStringContainsString('Unsubscribe', $html);
        $this->assertLessThan(strpos($html, '$1,500,000'), strpos($html, 'Sam Agent'), 'slots in the chosen order');
        $this->assertStringContainsString('background:#0B3D2E', $html);

        // Every piece is made and listed for the studio.
        app(MarketingAssets::class)->generate($listing);
        $kinds = DB::table('listing_marketing_assets')->where('listing_id', $listing->id)->pluck('kind')->countBy()->all();
        $this->assertSame(['brochure' => 3, 'dl_flyer' => 1, 'postcard' => 1, 'sign' => 2, 'social' => 8, 'window_card' => 2], collect($kinds)->sortKeys()->all());
    }

    public function test_agencies_copy_edit_and_choose_templates_and_live_pieces_follow(): void
    {
        $listing = $this->listing();
        $assets = app(MarketingAssets::class);
        $assets->generate($listing);

        $this->actingAs($this->principal)->get('/agency/marketing/templates')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/marketing/templates')->where('editor', true)->where('perListing', true)
            ->has('kinds', count(Layout::KINDS))
            ->where('choices', fn ($choices) => collect($choices)->firstWhere('kind', 'social')['moment'] === 'just_listed'));

        $classic = app(Templates::class)->builtIn('brochure', 'classic');
        $this->actingAs($this->principal)->post("/agency/marketing/templates/{$classic->id}/copy")->assertRedirect();
        $mine = MarketingTemplate::query()->where('owner', 'agency')->where('agency_id', $this->agency->id)->firstOrFail();
        $this->actingAs($this->principal)->get("/agency/marketing/templates/{$mine->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/marketing/template-editor')->where('spec.ordered', true)->has('listings', 1));

        // The live preview makes the unsaved layout on a real listing.
        $layout = ['preset' => 'classic', 'slots' => ['features', 'description'], 'colours' => ['band' => 'accent'], 'text' => ['cta' => 'Book a viewing']];
        $this->actingAs($this->principal)->get("/agency/marketing/templates/{$mine->id}/preview?".http_build_query(['layout' => json_encode($layout)]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->principal)->get("/agency/marketing/templates/{$mine->id}/preview?".http_build_query(['layout' => json_encode(['preset' => 'poster'])]))->assertStatus(422);

        Queue::fake();
        $this->actingAs($this->principal)->put("/agency/marketing/templates/{$mine->id}", ['name' => 'Harbour brochure', 'layout' => $layout])->assertSessionHasNoErrors();
        $this->actingAs($this->principal)->put("/agency/marketing/templates/{$mine->id}", ['name' => 'x', 'layout' => ['slots' => ['script']]])->assertSessionHasErrors('layout.slots');
        $this->assertSame(2, $mine->refresh()->version);
        $this->actingAs($this->principal)->post('/agency/marketing/templates/choices', ['kind' => 'brochure', 'moment' => 'any', 'template_id' => $mine->id])->assertSessionHasNoErrors();
        Queue::assertPushed(RegenerateMarketingAssets::class, fn (RegenerateMarketingAssets $job) => $job->listingId === $listing->id);

        $this->assertSame($mine->id, app(Templates::class)->resolve($listing, 'brochure')->id);
        $assets->generate($listing->refresh());
        $this->assertSame('template', $assets->present($listing)[0]['variant'], 'the agency template comes first');

        // Social choices can differ by moment.
        $photo = app(Templates::class)->builtIn('social', 'photo');
        $this->actingAs($this->principal)->post('/agency/marketing/templates/choices', ['kind' => 'social', 'moment' => 'sold', 'template_id' => $photo->id])->assertSessionHasNoErrors();
        $this->assertSame($photo->id, app(Templates::class)->resolve($listing, 'social', 'sold')->id);
        $this->assertSame(app(Templates::class)->builtIn('social')->id, app(Templates::class)->resolve($listing, 'social', 'just_listed')->id);

        // A template of another kind, or another agency's, can't be chosen.
        $this->actingAs($this->principal)->post('/agency/marketing/templates/choices', ['kind' => 'sign', 'moment' => 'any', 'template_id' => $mine->id])->assertSessionHasErrors('template');
        $other = $this->agency('pro');
        $theirs = MarketingTemplate::query()->create(['owner' => 'agency', 'agency_id' => $other->id, 'kind' => 'brochure', 'name' => 'Theirs', 'layout' => ['preset' => 'classic']]);
        $this->actingAs($this->principal)->post('/agency/marketing/templates/choices', ['kind' => 'brochure', 'moment' => 'any', 'template_id' => $theirs->id])->assertNotFound();
        $this->actingAs($this->principal)->get("/agency/marketing/templates/{$theirs->id}")->assertNotFound();

        // Agents can switch a listing's template in the studio, unless the agency turns that off.
        $compact = app(Templates::class)->builtIn('brochure', 'compact');
        $this->actingAs($this->principal)->postJson("/agency/listings/{$listing->public_id}/marketing/templates", ['kind' => 'brochure', 'template_id' => $compact->id])
            ->assertOk()->assertJsonPath('templates.0.own', $compact->id);
        $this->assertSame($compact->id, app(Templates::class)->resolve($listing, 'brochure')->id);
        $this->actingAs($this->principal)->put('/agency/marketing/templates/settings', ['templates_per_listing' => false])->assertSessionHasNoErrors();
        $this->assertSame($mine->id, app(Templates::class)->resolve($listing, 'brochure')->id);
        $this->actingAs($this->principal)->getJson("/agency/listings/{$listing->public_id}/marketing")->assertJsonPath('templates', null);

        // Deleting a template puts pieces back on the other choices.
        $this->actingAs($this->principal)->delete("/agency/marketing/templates/{$mine->id}")->assertRedirect('/agency/marketing/templates');
        $this->assertSame('classic', app(Templates::class)->resolve($listing, 'brochure')->options()->preset);

        // Agents can't change the agency's templates.
        $this->actingAs($this->sam)->get('/agency/marketing/templates')->assertForbidden();
    }

    public function test_starter_agencies_choose_but_do_not_edit(): void
    {
        $starter = $this->agency('starter');
        Storefront::query()->create(['agency_id' => $starter->id, 'name' => 'Starter', 'slug' => 'starter']);
        $boss = User::factory()->memberOf($starter, AgencyRole::Principal)->create();
        $classic = app(Templates::class)->builtIn('brochure', 'classic');
        $this->actingAs($boss)->get('/agency/marketing/templates')->assertInertia(fn (AssertableInertia $page) => $page->where('editor', false));
        $this->actingAs($boss)->post("/agency/marketing/templates/{$classic->id}/copy")->assertForbidden();
        $compact = app(Templates::class)->builtIn('brochure', 'compact');
        $this->actingAs($boss)->post('/agency/marketing/templates/choices', ['kind' => 'brochure', 'moment' => 'any', 'template_id' => $compact->id])->assertSessionHasNoErrors();
        $this->assertSame('compact', Storefront::query()->where('agency_id', $starter->id)->value('brochure_layout'), 'the storefront follows a built-in brochure choice');
    }

    public function test_network_head_office_locks_a_choice_for_every_office(): void
    {
        $network = $this->agency('network');
        Storefront::query()->create(['agency_id' => $network->id, 'name' => 'Coast', 'slug' => 'coast']);
        $boss = User::factory()->memberOf($network, AgencyRole::Principal)->create();
        $office = Office::query()->create(['agency_id' => $network->id, 'name' => 'Manly']);
        $templates = app(Templates::class);
        $compact = $templates->builtIn('brochure', 'compact');
        $photo = $templates->builtIn('brochure', 'photo_led');

        $this->actingAs($boss)->post('/agency/marketing/templates/choices?office='.$office->id, ['kind' => 'brochure', 'moment' => 'any', 'template_id' => $photo->id])->assertSessionHasNoErrors();
        $this->assertSame($photo->id, $templates->forAgency($network, $office->id, 'brochure')->id);
        $this->assertSame('classic', $templates->forAgency($network, null, 'brochure')->options()->preset);

        $this->actingAs($boss)->post('/agency/marketing/templates/choices', ['kind' => 'brochure', 'moment' => 'any', 'template_id' => $compact->id, 'locked' => true])->assertSessionHasNoErrors();
        $this->assertSame($compact->id, $templates->forAgency($network, $office->id, 'brochure')->id, 'locked by head office');
        $this->actingAs($boss)->post('/agency/marketing/templates/choices?office='.$office->id, ['kind' => 'brochure', 'moment' => 'any', 'template_id' => $photo->id])->assertSessionHasErrors('template');

        $this->actingAs($this->principal)->get('/agency/marketing/templates?office='.$office->id)->assertForbidden();
    }
}
