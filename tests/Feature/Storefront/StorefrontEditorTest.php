<?php

namespace Tests\Feature\Storefront;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Jobs\RegenerateMarketingAssets;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Storefront\Notifications\StorefrontEnquiryReceived;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class StorefrontEditorTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'http://harbour.stores.soldly.test';

    private Agency $agency;

    private Storefront $storefront;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.platform' => 'localhost']);
        Storage::fake('public');
        Storage::fake('local');
        Notification::fake();
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'licence_number' => '123456', 'licence_state' => 'NSW']);
        $this->storefront = Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour Private Sale', 'slug' => 'harbour']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Pat Principal']);
    }

    private function image(int $w, int $h): UploadedFile
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, 0x336699);
        ob_start();
        imagejpeg($im);

        return UploadedFile::fake()->createWithContent('photo.jpg', (string) ob_get_clean());
    }

    /**
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return [
            'name' => 'Harbour Private Sale', 'tagline' => 'Sell with Harbour', 'primary_color' => '#F5C542', 'brochure_layout' => 'photo_led',
            'about' => "We have sold homes in Manly since 1998.\n\nAsk us anything.",
            'contact' => ['address' => '1 The Corso, Manly NSW 2095', 'phone' => '02 9999 0000', 'email' => 'hello@harbour.test', 'hours' => 'Mon to Sat, 9 to 5'],
            'social_links' => ['facebook' => 'https://www.facebook.com/harbour', 'instagram' => ''],
            ...$overrides,
        ];
    }

    public function test_principals_brand_their_storefront_and_live_pieces_are_remade(): void
    {
        Queue::fake();
        $live = Listing::factory()->create(['agency_id' => $this->agency->id, 'status' => ListingStatus::Active, 'price_max' => null]);
        Listing::factory()->create(['agency_id' => $this->agency->id, 'status' => ListingStatus::Draft, 'price_max' => null]);

        $this->actingAs($this->principal)->get('/agency/storefront')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('storefront-editor')->where('storefront.name', 'Harbour Private Sale')->where('layouts.compact', 'Compact'));

        $this->actingAs($this->principal)->post('/agency/storefront', [...$this->form(), 'hero' => $this->image(1600, 900)])->assertSessionHasNoErrors();

        $this->storefront->refresh();
        $this->assertSame('#F5C542', $this->storefront->primary_color);
        $this->assertSame('photo_led', $this->storefront->brochure_layout);
        $this->assertSame(['facebook' => 'https://www.facebook.com/harbour'], $this->storefront->social_links);
        $this->assertSame('02 9999 0000', $this->storefront->contact['phone'] ?? null);
        Storage::disk('public')->assertExists((string) $this->storefront->hero_path);
        Queue::assertPushed(RegenerateMarketingAssets::class, 1);
        Queue::assertPushed(RegenerateMarketingAssets::class, fn (RegenerateMarketingAssets $job) => $job->listingId === $live->id);

        // Light colours get a darker shade for text, and dark text on buttons.
        $public = $this->storefront->toPublicArray();
        $this->assertNotSame('#F5C542', $public['accent_color']);
        $this->assertSame('Licence 123456 (NSW)', $public['licence']);
        $this->assertTrue($public['has_about']);
    }

    public function test_the_editor_checks_what_it_is_given(): void
    {
        $this->actingAs($this->principal)->post('/agency/storefront', $this->form(['social_links' => ['facebook' => 'https://evil.test/harbour']]))
            ->assertSessionHasErrors('social_links.facebook');
        $this->actingAs($this->principal)->post('/agency/storefront', [...$this->form(), 'hero' => $this->image(600, 400)])
            ->assertSessionHasErrors('hero');
        $this->actingAs($this->principal)->post('/agency/storefront', $this->form(['brochure_layout' => 'poster', 'primary_color' => 'red']))
            ->assertSessionHasErrors(['brochure_layout', 'primary_color']);
        $this->actingAs($this->principal)->post('/agency/storefront', [...$this->form(), 'logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg onload="alert(1)"/>')])
            ->assertSessionHasErrors('logo');

        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->post('/agency/storefront', $this->form())->assertForbidden();
    }

    public function test_the_team_page_shows_only_chosen_members(): void
    {
        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Alex Agent']);
        $outsider = User::factory()->create();

        $this->get(self::SITE.'/our-team')->assertNotFound();
        $this->actingAs($this->principal)->put('/agency/storefront/team', ['members' => [
            ['user_id' => $agent->id, 'show' => true, 'title' => 'Sales agent', 'phone' => '0400 000 000'],
            ['user_id' => $this->principal->id, 'show' => false],
            ['user_id' => $outsider->id, 'show' => true],
        ]])->assertSessionHasNoErrors();

        $this->get(self::SITE.'/our-team')->assertInertia(fn (AssertableInertia $page) => $page->component('storefront/team')
            ->has('team', 1)->where('team.0.name', 'Alex Agent')->where('team.0.title', 'Sales agent')->where('team.0.role', null));
        $this->get(self::SITE.'/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('team.0.name', 'Alex Agent')->where('storefront.has_team', true));
    }

    public function test_about_and_contact_pages(): void
    {
        $this->get(self::SITE.'/about-us')->assertNotFound();
        $this->storefront->update(['about' => 'Local since 1998.']);
        $this->get(self::SITE.'/about-us')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('storefront/about'));
        $this->assertStringContainsString(self::SITE.'/about-us', (string) $this->get(self::SITE.'/sitemap.xml')->getContent());

        $this->get(self::SITE.'/contact-us')->assertOk();
        $this->post(self::SITE.'/contact-us', ['name' => 'Bea', 'email' => 'bea@example.test', 'message' => 'Can you help me sell?'])->assertSessionHasNoErrors();
        $this->assertSame($this->agency->id, Enquiry::acrossAgencies()->sole()->agency_id);
        Notification::assertSentTo($this->principal, StorefrontEnquiryReceived::class);
        $this->post(self::SITE.'/contact-us', ['name' => 'Bot', 'email' => 'b@example.test', 'message' => 'x', 'website' => 'spam'])->assertSessionHasErrors('website');

        $this->post('http://homes.soldly.test/contact-us', ['name' => 'Cy', 'email' => 'cy@example.test', 'message' => 'Hello'])->assertSessionHasNoErrors();
        $this->assertSame(2, Enquiry::acrossAgencies()->count());
        Notification::assertSentOnDemand(StorefrontEnquiryReceived::class);
    }

    public function test_the_soldly_team_edits_soldlys_own_storefront(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/storefront')->assertInertia(fn (AssertableInertia $page) => $page->component('storefront-editor')->where('storefront.is_house', true));
        $this->actingAs($admin)->post('/admin/storefront', $this->form(['name' => 'SoldSolo Homes', 'primary_color' => '#1F5C4A']))->assertSessionHasNoErrors();
        $this->assertSame('Mon to Sat, 9 to 5', Storefront::query()->where('is_house', true)->sole()->contact['hours'] ?? null);

        $this->actingAs($this->principal)->get('/admin/storefront')->assertForbidden();
    }

    public function test_the_storefront_home_shows_listings_and_sold_homes(): void
    {
        Listing::factory()->create(['agency_id' => $this->agency->id, 'status' => ListingStatus::Active, 'listed_at' => now(), 'price_max' => null, 'headline' => 'For sale one']);
        Listing::factory()->create(['agency_id' => $this->agency->id, 'status' => ListingStatus::Sold, 'sold_at' => now(), 'price_max' => null]);
        Listing::factory()->create(['agency_id' => null, 'status' => ListingStatus::Active, 'price_max' => null]); // another storefront's

        $this->get(self::SITE.'/')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('listings', 1)->where('listings.0.headline', 'For sale one')->has('sold', 1));
    }
}
