<?php

namespace Tests\Feature\Brand;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Ai\NoAiClient;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Campaigns\SocialCaptions;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Listing\Reels\ListingReel;
use App\Domain\Marketing\Templates\SocialImageRenderer;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 46.1: a social caption for each platform, from the listing's facts only, with honest checks. */
class SocialCaptionsTest extends TestCase
{
    use RefreshDatabase;

    private FakeAiClient $ai;

    private Agency $agency;

    private User $sam;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test']);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->ai = new FakeAiClient;
        $this->app->instance(AiClient::class, $this->ai);
        Storefront::query()->create(['is_house' => true, 'name' => 'Homes', 'slug' => 'house']);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->listing = Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->sam->id, 'status' => ListingStatus::Active,
            'category' => PropertyCategory::Residential, 'suburb_name' => 'Manly', 'state' => 'NSW', 'headline' => 'Sunny home near the beach', 'bedrooms' => 3]);
    }

    private function aiReply(array $over = []): void
    {
        $this->ai->push((string) json_encode([...[
            'facebook' => "Just listed in Manly: a sunny three-bedroom home.\nhttps://x.test/p",
            'instagram' => "Just listed in Manly ☀️\nLink in bio.\n#ManlyRealEstate #Manly #NSW-RealEstate #a #b #c #d",
            'linkedin' => "Now listed: a three-bedroom home in Manly.\nhttps://x.test/p",
            'sms' => 'Just listed in Manly: https://x.test/p',
            'alt_text' => 'Front of a three-bedroom home in Manly',
        ], ...$over]));
    }

    public function test_each_platform_gets_its_own_caption_and_hashtags_are_cleaned_to_five(): void
    {
        $this->aiReply();
        $out = app(SocialCaptions::class)->write($this->listing, 'just_listed', 'premium');

        $this->assertTrue($out['ai']);
        $this->assertSame('premium', $out['tone']);
        $this->assertStringContainsString('Tone: Premium', (string) $this->ai->calls[0]['content'][0]['text']);
        $this->assertStringContainsString('use only the facts given', (string) $this->ai->calls[0]['system']);
        $this->assertStringContainsString('#NSWRealEstate', $out['instagram']);
        $this->assertSame(5, substr_count($out['instagram'], '#'));
        $this->assertStringNotContainsString('#', $out['linkedin']);
        $this->assertSame('Front of a three-bedroom home in Manly', $out['alt_text']);
    }

    public function test_bad_or_missing_ai_text_falls_back_to_plain_facts(): void
    {
        $this->aiReply(['facebook' => 'Call me on 0412 345 678!', 'linkedin' => '']);
        $out = app(SocialCaptions::class)->write($this->listing, 'just_listed');
        $this->assertStringStartsWith('Just listed in Manly: Sunny home near the beach.', $out['facebook']);
        $this->assertStringStartsWith('Just listed in Manly', $out['linkedin']);

        $this->app->instance(AiClient::class, new NoAiClient);
        $plain = app(SocialCaptions::class)->write($this->listing, 'sold');
        $this->assertFalse($plain['ai']);
        $this->assertStringContainsString('#ManlyRealEstate', $plain['instagram']);
        $this->assertStringContainsString('Link in bio', $plain['instagram']);
    }

    public function test_risky_wording_is_flagged_per_platform(): void
    {
        $issues = app(SocialCaptions::class)->issues($this->listing, ['facebook' => 'The best home in Manly, won\'t last!', 'instagram' => 'Sunny home', 'linkedin' => 'A home']);
        $this->assertArrayHasKey('facebook', $issues);
        $this->assertArrayNotHasKey('instagram', $issues);
    }

    public function test_agents_edit_each_platform_rewrite_in_a_tone_and_the_right_caption_is_used_per_channel(): void
    {
        $c = Campaign::query()->create(['agency_id' => $this->agency->id, 'listing_id' => $this->listing->id, 'moment' => 'just_listed', 'token' => str_repeat('a', 24), 'status' => 'waiting',
            'caption' => 'Old one', 'captions' => ['facebook' => 'FB words', 'instagram' => 'IG words', 'linkedin' => 'LI words']]);
        $this->assertSame(['FB words', 'IG words', 'LI words'], [$c->captionFor('facebook'), $c->captionFor('instagram'), $c->captionFor('linkedin')]);

        $this->actingAs($this->sam)->get("/agent/campaigns/{$c->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('campaign.captions.instagram', 'IG words')->has('tones', 3));
        $this->put("/agent/campaigns/{$c->id}", ['captions' => ['instagram' => 'New IG words'], 'alt_text' => 'A brick house'])->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame(['FB words', 'New IG words', 'A brick house'], [$c->captionFor('facebook'), $c->captionFor('instagram'), $c->alt_text]);

        $this->aiReply();
        $this->post("/agent/campaigns/{$c->id}/rewrite", ['tone' => 'straightforward'])->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame('straightforward', $c->tone);
        $this->assertStringContainsString('Link in bio', $c->captionFor('instagram'));

        // Older campaigns without per-platform captions keep using the single caption.
        $old = Campaign::query()->create(['agency_id' => $this->agency->id, 'listing_id' => $this->listing->id, 'moment' => 'sold', 'token' => str_repeat('b', 24), 'status' => 'waiting', 'caption' => 'Single']);
        $this->assertSame('Single', $old->captionFor('linkedin'));
    }

    public function test_private_sellers_get_captions_to_copy(): void
    {
        $seller = User::factory()->create();
        $mine = Listing::factory()->create(['agency_id' => null, 'seller_id' => $seller->id, 'status' => ListingStatus::Active, 'suburb_name' => 'Geelong', 'state' => 'VIC']);
        $this->aiReply();
        $this->actingAs($seller)->postJson("/seller/listings/{$mine->public_id}/marketing/captions", ['moment' => 'open_home', 'tone' => 'warm'])->assertOk()
            ->assertJsonPath('captions.tone', 'warm')->assertJsonStructure(['captions' => ['facebook', 'instagram', 'linkedin', 'sms', 'alt_text'], 'issues']);
        $this->actingAs(User::factory()->create())->postJson("/seller/listings/{$mine->public_id}/marketing/captions", ['moment' => 'open_home', 'tone' => 'warm'])->assertForbidden();
    }

    /** Sprint 46.3: private sellers see each post as it will look, with checks, before copying it. */
    public function test_private_sellers_see_previews_with_checks(): void
    {
        $seller = User::factory()->create();
        $mine = Listing::factory()->create(['agency_id' => null, 'seller_id' => $seller->id, 'status' => ListingStatus::Active, 'suburb_name' => 'Geelong', 'state' => 'VIC']);
        app(MediaStore::class)->put('m/p1.jpg', 'x', 'image/jpeg');
        ListingMedia::query()->create(['listing_id' => $mine->id, 'type' => MediaType::Photo, 'path' => 'm/p1.jpg',
            'variant_paths' => ['large' => 'm/p1.jpg'], 'position' => 1, 'is_hero' => true, 'is_digitally_altered' => true]);
        $this->aiReply(['facebook' => 'Just listed in Geelong: the best home.']);
        $previews = collect($this->actingAs($seller)->postJson("/seller/listings/{$mine->public_id}/marketing/captions", ['moment' => 'just_listed', 'tone' => 'warm'])
            ->assertOk()->json('previews'))->keyBy('channel');
        $this->assertSame(['facebook', 'instagram', 'linkedin'], $previews->keys()->all());
        $fb = $previews['facebook'];
        $this->assertStringContainsString("\n", $fb['text']); // the listing link goes under the words
        $this->assertFalse(collect($fb['checks'])->firstWhere('key', 'words')['ok']);
        $this->assertFalse(collect($fb['checks'])->firstWhere('key', 'image')['ok']); // no marketing pieces made yet
        $this->assertTrue(collect($fb['checks'])->firstWhere('key', 'altered')['ok']);
        $this->assertStringContainsString('your own account', collect($fb['checks'])->firstWhere('key', 'account')['detail']);
        $this->assertNotNull($previews['linkedin']['link']);
        $this->assertArrayNotHasKey('instagram_reels', $previews->all()); // no video yet

        // Once the video is ready, an Instagram Reels preview shows it with a download (Sprint 46.4).
        app(MediaStore::class)->put('reels/v.mp4', 'VIDEO', 'video/mp4');
        ListingReel::query()->create(['listing_id' => $mine->id, 'status' => 'ready', 'path' => 'reels/v.mp4', 'poster_path' => 'reels/v.jpg',
            'made_from' => str_repeat('a', 64), 'seconds' => '26.0', 'made_at' => now()]);
        $this->aiReply();
        $reels = collect($this->postJson("/seller/listings/{$mine->public_id}/marketing/captions", ['moment' => 'just_listed', 'tone' => 'warm'])->json('previews'))
            ->firstWhere('channel', 'instagram_reels');
        $this->assertNotNull($reels['video']);
        $this->assertNotNull($reels['download']);
        $this->assertTrue(collect($reels['checks'])->firstWhere('key', 'length')['ok']);
        $this->assertStringContainsString('Instagram app', collect($reels['checks'])->firstWhere('key', 'account')['detail']);
    }

    /** Sprint 46.3: an altered cover photo is labelled on the social image too. */
    public function test_social_images_label_an_altered_cover_photo(): void
    {
        $im = imagecreatetruecolor(800, 600);
        imagefill($im, 0, 0, 0x336699);
        ob_start();
        imagejpeg($im);
        $photo = (string) ob_get_clean();
        $data = ['brand' => ['name' => 'Harbour', 'colour' => '#0B3D2E', 'text' => '#FFFFFF', 'logo' => null, 'lines' => []],
            'listing' => ['photos' => [$photo], 'photos_altered' => [false], 'price' => '$1,000,000', 'address' => '1 Beach Rd, Manly', 'facts' => ['3 beds'], 'headline' => 'Sunny', 'rental' => false]];
        $renderer = app(SocialImageRenderer::class);
        $plain = $renderer->render($data, 'square', 'just_listed');
        $data['listing']['photos_altered'] = [true];
        $labelled = $renderer->render($data, 'square', 'just_listed');
        $this->assertNotSame(md5($plain), md5($labelled));
    }
}
