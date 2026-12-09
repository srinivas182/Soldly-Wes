<?php

namespace Tests\Feature\Widget;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Api\Webhooks\WebhookEndpoint;
use App\Domain\Contact\Models\Contact;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Http\SafeUrl;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class WidgetTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'https://harbourrealty.com.au';

    private Agency $agency;

    private User $principal;

    private Storefront $storefront;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test']);
        Notification::fake();
        $this->app->instance(SafeUrl::class, new SafeUrl(fn (string $host): array => ['93.184.216.34']));
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'status' => AgencyStatus::Active]);
        $this->storefront = Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
    }

    private function key(array $domains = ['harbourrealty.com.au']): string
    {
        $this->actingAs($this->principal)->post('/agency/website/keys', ['domains' => $domains])->assertSessionHasNoErrors();

        return (string) DB::table('widget_keys')->latest('id')->value('key');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function listing(array $attributes = []): Listing
    {
        return Listing::factory()->create(['agency_id' => $this->agency->id, 'status' => ListingStatus::Active, 'listed_at' => now()->subDay(), 'headline' => 'Sunny home',
            'street_number' => '12', 'street_name' => 'Harbour St', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'display_street_address' => true, ...$attributes]);
    }

    public function test_keys_work_only_on_the_agencys_sites_with_cors_for_them(): void
    {
        $this->actingAs($this->principal)->post('/agency/website/keys', ['domains' => ['not a site']])->assertSessionHasErrors('domains.0');
        $key = $this->key(['https://www.harbourrealty.com.au/', '*.harbour.net.au']);
        $this->assertSame(['harbourrealty.com.au', '*.harbour.net.au'], json_decode((string) DB::table('widget_keys')->value('domains'), true));
        $this->listing();

        $this->getJson("/api/widget/v1/listings?key={$key}", ['Origin' => self::SITE])->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', self::SITE)->assertJsonPath('data.0.address', '12 Harbour St, Manly NSW 2095');
        $this->getJson("/api/widget/v1/listings?key={$key}", ['Origin' => 'https://www.harbourrealty.com.au'])->assertOk();
        $this->getJson("/api/widget/v1/listings?key={$key}", ['Origin' => 'https://shop.harbour.net.au'])->assertOk();
        $this->getJson("/api/widget/v1/listings?key={$key}", ['Origin' => 'https://copycat.example.com'])->assertForbidden();
        $this->getJson("/api/widget/v1/listings?key={$key}")->assertForbidden();
        $this->call('OPTIONS', "/api/widget/v1/enquiries?key={$key}", [], [], [], ['HTTP_ORIGIN' => self::SITE, 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST'])
            ->assertNoContent()->assertHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');

        $id = (int) DB::table('widget_keys')->value('id');
        $this->actingAs($this->principal)->delete("/agency/website/keys/{$id}");
        $this->getJson("/api/widget/v1/listings?key={$key}", ['Origin' => self::SITE])->assertForbidden();
    }

    public function test_the_widget_reads_the_brand_listings_and_sold_results_as_buyers_see_them(): void
    {
        $key = $this->key();
        $home = $this->listing();
        $this->listing(['status' => ListingStatus::Sold, 'sold_at' => now()->subWeek(), 'street_number' => '14', 'just_sold_consent' => null]);
        $this->listing(['status' => ListingStatus::Draft, 'listed_at' => null, 'street_number' => '16']);
        $this->listing(['agency_id' => Agency::factory()->create()->id, 'street_number' => '18']);

        $this->getJson("/api/widget/v1/config?key={$key}", ['Origin' => self::SITE])->assertOk()->assertJsonPath('data.agency', 'Harbour Realty')
            ->assertJsonPath('data.consent', fn (string $c) => str_contains($c, 'Harbour Realty can email me'));
        $this->getJson("/api/widget/v1/listings?key={$key}", ['Origin' => self::SITE])->assertJsonCount(1, 'data')->assertJsonPath('total', 1);
        $sold = $this->getJson("/api/widget/v1/listings?key={$key}&type=sold", ['Origin' => self::SITE])->assertJsonCount(1, 'data')->json('data.0');
        $this->assertSame('Manly', $sold['address'], 'no street without the vendor’s consent');
        $this->getJson("/api/widget/v1/listings/{$home->public_id}?key={$key}", ['Origin' => self::SITE])->assertOk()->assertJsonPath('data.id', $home->public_id);
    }

    public function test_enquiries_and_bookings_from_the_widget_reach_the_inbox_as_website_widget_leads(): void
    {
        $key = $this->key();
        $home = $this->listing();
        $inspection = Inspection::query()->create(['listing_id' => $home->id, 'type' => 'open_home', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addMinutes(30), 'capacity' => 1]);
        $origin = ['Origin' => self::SITE];

        $this->postJson("/api/widget/v1/enquiries?key={$key}", ['listing_id' => $home->public_id, 'name' => 'Bea', 'email' => 'bea@buyer.test', 'message' => 'Hi', 'marketing' => true], $origin)->assertCreated();
        $enquiry = Enquiry::acrossAgencies()->sole();
        $this->assertSame(EnquirySource::Widget, $enquiry->source);
        $this->assertSame('Website widget (harbourrealty.com.au)', $enquiry->source_detail);
        $this->assertStringContainsString('Harbour Realty can email me', (string) Contact::query()->withoutGlobalScopes()->where('email', 'bea@buyer.test')->sole()->consents()->value('wording'));
        $this->postJson("/api/widget/v1/enquiries?key={$key}", ['listing_id' => $home->public_id, 'name' => 'Bot', 'email' => 'bot@spam.test', 'website' => 'http://spam'], $origin)->assertStatus(422);

        $this->postJson("/api/widget/v1/inspections/{$inspection->id}/bookings?key={$key}", ['name' => 'Cam', 'email' => 'cam@buyer.test'], $origin)->assertCreated();
        $this->assertSame('widget', InspectionBooking::query()->value('source'));
        $this->postJson("/api/widget/v1/inspections/{$inspection->id}/bookings?key={$key}", ['name' => 'Dee', 'email' => 'dee@buyer.test'], $origin)->assertStatus(409)->assertJsonPath('message', fn (string $m) => str_contains($m, 'full'));
    }

    public function test_wordpress_gets_a_key_registers_its_webhook_and_learns_the_main_site(): void
    {
        $this->actingAs($this->principal)->post('/agency/website/wordpress-key')->assertSessionHas('wordpress_key');
        $wp = (string) session('wordpress_key');
        $this->assertMatchesRegularExpression('/^wp_cl_[a-z0-9]{24}\.sk_[A-Za-z0-9]{48}$/', $wp);
        [$id, $secret] = explode('.', substr($wp, 3), 2);
        $this->assertSame('WordPress site', ApiClient::query()->where('client_id', $id)->value('name'));
        $token = (string) $this->postJson('/api/v2/oauth/token', ['grant_type' => 'client_credentials', 'client_id' => $id, 'client_secret' => $secret])->json('access_token');

        $this->withToken($token)->postJson('/api/v2/webhooks', ['url' => 'https://harbourrealty.com.au/wp-json/soldly/v1/webhook'])->assertCreated()->assertJsonPath('data.secret', fn (string $s) => str_starts_with($s, 'whsec_'));
        $this->withToken($token)->postJson('/api/v2/webhooks', ['url' => 'https://harbourrealty.com.au/wp-json/soldly/v1/webhook', 'events' => ['listing.sold']])->assertCreated();
        $this->assertSame(1, WebhookEndpoint::query()->count(), 'registering again replaces the address');
        $this->withToken($token)->getJson('/api/v2/site')->assertOk()->assertJsonPath('data.main_site', 'storefront');

        // The agency makes its website the main address: the storefront points search engines there.
        $this->actingAs($this->principal)->put('/agency/website/main-site', ['main_site' => 'website', 'website_listing_url' => 'https://harbourrealty.com.au/listings'])->assertSessionHasErrors('website_listing_url');
        $this->actingAs($this->principal)->put('/agency/website/main-site', ['main_site' => 'website', 'website_listing_url' => 'https://harbourrealty.com.au/listings/{id}'])->assertSessionHasNoErrors();
        $this->flushHeaders()->withToken($token)->getJson('/api/v2/site')->assertJsonPath('data.main_site', 'website');
        $home = $this->listing();
        $page = (string) $this->get('http://harbour.stores.soldly.test/property/'.str('manly nsw 2095')->slug().'-'.strtolower($home->public_id))->getContent();
        $this->assertStringContainsString('<link rel="canonical" href="https://harbourrealty.com.au/listings/'.strtolower($home->public_id).'"', $page);
    }

    public function test_the_website_page_shows_keys_snippets_and_the_plugin(): void
    {
        $key = $this->key();
        $this->actingAs($this->principal)->get('/agency/website')->assertInertia(fn (AssertableInertia $p) => $p->component('areas/agency/website')
            ->where('keys.0.key', $key)->where('mainSite.main_site', 'storefront'));
        $response = $this->actingAs($this->principal)->get('/agency/website/wordpress-plugin.zip')->assertOk();
        $file = $response->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        $zip->open($file);
        $this->assertNotFalse($zip->locateName('soldly-listings/soldly-listings.php'));
        $this->assertNotFalse($zip->locateName('soldly-listings/readme.txt'));
        $zip->close();
        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->get('/agency/website')->assertForbidden();
    }
}
