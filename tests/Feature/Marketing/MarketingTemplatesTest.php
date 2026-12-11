<?php

namespace Tests\Feature\Marketing;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Marketing\Consumers\MarketingConsumer;
use App\Domain\Marketing\Jobs\RegenerateMarketingAssets;
use App\Domain\Marketing\Templates\BrochureRenderer;
use App\Domain\Marketing\Templates\MarketingAssets;
use App\Domain\Marketing\Templates\MarketingData;
use App\Domain\Marketing\Templates\PdfDocument;
use App\Domain\Marketing\Templates\QrCode;
use App\Domain\Marketing\Templates\SignRenderer;
use App\Domain\Marketing\Templates\SocialImageRenderer;
use App\Domain\Shared\Outbox\OutboxEvent;
use App\Domain\Storefront\Branding\Colours;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MarketingTemplatesTest extends TestCase
{
    use RefreshDatabase;

    /** The JS encoder's grid for "hi" (resources/js/lib/qr.ts), row by row. */
    private const QR_HI = '111111100111101111111/100000100110101000001/101110101101101011101/101110101100101011101/101110101001101011101/100000101100101000001/111111101010101111111/000000001011100000000/101111100000101111100/011101010010100100001/001100110101010011110/111010000100000110100/111010100001010010101/000000001001111001001/111111100010101100010/100000101111111001001/101110101000100100100/101110101110100100100/101110101001010011100/100000100110000110100/111111101011010011110';

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.platform' => 'localhost']);
        Storage::fake('local');
        Storage::fake('public');
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house', 'primary_color' => '#1F5C4A']);
        $this->seller = User::factory()->create(['email' => 'kate.seller@example.test', 'phone' => '0412 345 678']);
    }

    private function jpeg(int $colour, int $w = 1600, int $h = 1200): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, $colour);
        ob_start();
        imagejpeg($im);

        return (string) ob_get_clean();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function listing(array $attributes = [], int $photos = 3): Listing
    {
        $listing = Listing::factory()->create([
            'agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'listing_type' => ListingType::Sale,
            'category' => PropertyCategory::Residential, 'property_type' => 'house', 'street_number' => '12', 'street_name' => 'Harbour St',
            'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'display_street_address' => true, 'headline' => 'Sunny home near the beach',
            'description' => str_repeat('Timber floors and a north-facing deck. ', 120), 'bedrooms' => 3, 'bathrooms' => 2, 'car_spaces' => 1,
            'price_mode' => 'exact', 'price_min' => 1500000, 'price_max' => null, 'features' => ['dishwasher'], ...$attributes,
        ]);
        $store = app(MediaStore::class);
        for ($i = 1; $i <= $photos; $i++) {
            $path = "listings/{$listing->public_id}/p{$i}/large.jpg";
            $store->put($path, $this->jpeg(0x336699 + $i), 'image/jpeg');
            ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => MediaType::Photo, 'path' => $path, 'variant_paths' => ['large' => $path], 'position' => $i, 'is_hero' => $i === 1]);
        }

        return $listing;
    }

    /** Uncompressed page content of a PDF, for checking the words on it. */
    private function pdfText(string $pdf): string
    {
        preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $m);
        $text = '';
        foreach ($m[1] as $stream) {
            $plain = @gzuncompress($stream);
            if ($plain !== false) {
                $text .= $plain;
            }
        }

        return $text;
    }

    public function test_the_qr_encoder_matches_the_browser_one(): void
    {
        $rows = array_map(fn (array $row) => implode('', array_map(fn (bool $d) => $d ? '1' : '0', $row)), app(QrCode::class)->matrix('hi'));
        $this->assertSame(self::QR_HI, implode('/', $rows));
        $this->assertCount(37, app(QrCode::class)->matrix('https://homes.soldly.test/property/manly-nsw-2095-01m9b7vszv2wxphnp9496vf8wm'));
    }

    public function test_the_pdf_writer_makes_a_valid_file(): void
    {
        $pdf = (new PdfDocument('Test'))->addPage(595.28, 841.89)->rect(0, 0, 100, 50, '#1F5C4A')->text(10, 10, 'Café (draft) \\ 50%', 12)
            ->image($this->jpeg(0x123456, 400, 300), 0, 60, 200, 100)->link(0, 0, 10, 10, 'https://example.test/a')->output();

        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringEndsWith("%%EOF\n", $pdf);
        // Every cross-reference entry points at its object.
        preg_match('/startxref\n(\d+)/', $pdf, $start);
        preg_match_all('/^(\d{10}) 00000 n $/m', substr($pdf, (int) $start[1]), $offsets);
        foreach ($offsets[1] as $i => $offset) {
            $this->assertStringStartsWith(($i + 1).' 0 obj', substr($pdf, (int) $offset, 12));
        }
        $this->assertStringContainsString('(Caf'.chr(0xE9).' \\(draft\\) \\\\ 50%) Tj', $this->pdfText($pdf));
        $this->assertStringContainsString('/URI (https://example.test/a)', $pdf);
        $this->assertStringContainsString('/Filter /DCTDecode', $pdf);
    }

    public function test_brochures_signs_and_social_images_are_made_in_the_brand(): void
    {
        $listing = $this->listing();
        $data = app(MarketingData::class)->for($listing);
        $this->assertSame('Private sale. Enquire online and the owner will reply.', $data['brand']['lines'][0]);
        $this->assertSame('http://homes.soldly.test'.app(PublicListings::class)->path($listing), $data['listing']['url']);

        $classic = app(BrochureRenderer::class)->render($data, 'classic');
        $this->assertGreaterThanOrEqual(2, preg_match_all('#/Type /Page /#', $classic)); // long text runs on
        $this->assertSame(1, preg_match_all('#/Type /Page /#', app(BrochureRenderer::class)->render($data, 'compact')));
        $text = $this->pdfText($classic);
        $this->assertStringContainsString('($1,500,000) Tj', $text);
        $this->assertStringContainsString('(Scan for every photo, to enquire or to make an offer) Tj', $text);
        $this->assertStringContainsString('/URI ('.$data['listing']['url'].')', $classic);
        foreach (['kate.seller', '0412'] as $private) {
            $this->assertStringNotContainsString($private, $text.$classic);
        }

        $sign = app(SignRenderer::class)->render($data, '1200x900', 'just_listed');
        $this->assertStringContainsString('/MediaBox [0 0 3418.58 2568.19]', $sign); // 1206 × 906 mm with bleed
        $this->assertStringContainsString('(JUST LISTED) Tj', $this->pdfText($sign));

        foreach (SocialImageRenderer::SIZES as $size => [$w, $h]) {
            [$iw, $ih] = getimagesizefromstring(app(SocialImageRenderer::class)->render($data, $size, 'sold')) ?: [0, 0];
            $this->assertSame([$w, $h], [$iw, $ih]);
        }
    }

    public function test_light_brand_colours_are_darkened_for_readable_text(): void
    {
        $this->assertSame('#1F5C4A', Colours::accessible('#1F5C4A'));
        $light = Colours::accessible('#F5C542');
        $this->assertGreaterThanOrEqual(4.5, Colours::contrast($light, '#FFFFFF'));
        $this->assertSame('#FFFFFF', Colours::textOn($light));
        $this->assertSame(Colours::INK, Colours::textOn('#F5C542'));
    }

    public function test_pieces_are_made_once_remade_on_change_and_follow_the_status(): void
    {
        $listing = $this->listing();
        $assets = app(MarketingAssets::class);

        $this->assertTrue($assets->generate($listing));
        $rows = DB::table('listing_marketing_assets')->where('listing_id', $listing->id)->orderBy('id')->get();
        $this->assertCount(17, $rows); // 3 brochures, 2 window cards, 2 signs, a just-listed postcard and DL flyer, 4 sizes × (just listed, new price)
        $paths = $rows->pluck('path')->all();

        $assets->generate($listing->refresh());
        $this->assertSame($paths, DB::table('listing_marketing_assets')->where('listing_id', $listing->id)->orderBy('id')->pluck('path')->all());

        $listing->forceFill(['price_min' => 1400000])->save();
        $assets->generate($listing->refresh());
        $this->assertNotSame($paths, DB::table('listing_marketing_assets')->where('listing_id', $listing->id)->orderBy('id')->pluck('path')->all());
        $this->assertNull(app(MediaStore::class)->get($paths[0]), 'old files are removed');

        $listing->moveTo(ListingStatus::Sold);
        $assets->generate($listing->refresh());
        $this->assertSame(['link-sold', 'portrait-sold', 'square-sold', 'story-sold'], DB::table('listing_marketing_assets')->where('listing_id', $listing->id)->where('kind', 'social')->orderBy('variant')->pluck('variant')->all());

        $this->assertFalse($assets->generate($this->listing([], photos: 0)));
    }

    public function test_listing_changes_queue_a_remake_and_live_pages_share_the_image(): void
    {
        Queue::fake();
        $listing = $this->listing();
        app(MarketingConsumer::class)->handle(new OutboxEvent(['aggregate_type' => 'listing', 'aggregate_id' => $listing->id, 'type' => 'listing.updated']));
        Queue::assertPushed(RegenerateMarketingAssets::class, fn (RegenerateMarketingAssets $job) => $job->listingId === $listing->id);

        (new RegenerateMarketingAssets($listing->id))->handle(app(MarketingAssets::class));
        $path = app(PublicListings::class)->path($listing);
        $this->get('http://homes.soldly.test'.$path)->assertSee('<meta property="og:image" content="http://homes.soldly.test/listing-share/'.$listing->public_id.'.jpg">', false);
        $this->get('http://homes.soldly.test/listing-share/'.$listing->public_id.'.jpg')->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        // Drafts are not made automatically.
        $draft = $this->listing(['status' => ListingStatus::Draft]);
        (new RegenerateMarketingAssets($draft->id))->handle(app(MarketingAssets::class));
        $this->assertSame(0, DB::table('listing_marketing_assets')->where('listing_id', $draft->id)->count());
    }

    public function test_sellers_and_agency_staff_download_the_pieces(): void
    {
        $listing = $this->listing(['status' => ListingStatus::Draft]); // drafts are made on request
        $base = "/seller/listings/{$listing->public_id}/marketing";

        $this->actingAs($this->seller)->getJson($base)->assertOk()->assertJsonPath('assets', []);
        $this->actingAs($this->seller)->postJson($base)->assertOk()
            ->assertJsonPath('assets.0.kind', 'brochure')
            ->assertJsonPath('assets.0.label', 'Brochure, Classic (A4 PDF)')
            ->assertJsonPath('assets.3.label', 'Window card, A3 landscape (PDF with 3 mm bleed)')
            ->assertJsonPath('assets.5.label', 'Signboard artwork, 1200 × 900 mm (PDF with 3 mm bleed)')
            ->assertJsonPath('templates', null);
        $this->actingAs($this->seller)->postJson('/seller/listings/'.$this->listing([], photos: 0)->public_id.'/marketing')
            ->assertStatus(422)->assertJsonPath('errors.marketing.0', 'Add at least one photo first.');

        $agency = Agency::factory()->create();
        Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'Harbour', 'slug' => 'harbour', 'brochure_layout' => 'compact']);
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        $agencyListing = $this->listing(['agency_id' => $agency->id, 'seller_id' => null]);
        $this->actingAs($principal)->postJson("/agency/listings/{$agencyListing->public_id}/marketing")->assertOk()
            ->assertJsonPath('assets.0.variant', 'compact'); // the storefront's layout first
    }
}
