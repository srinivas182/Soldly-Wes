<?php

namespace Tests\Feature\Seller;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Demo\Demo;
use App\Domain\Seller\Notifications\PortalPricesToCheck;
use App\Domain\Seller\Portals\PortalPrice;
use App\Domain\Syndication\Models\Portal;
use App\Models\User;
use Database\Seeders\PortalSeeder;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 75.3 (minutes of 2 Jan 2027): portal prices as CSV or Excel, and the AI price check HQ approves. */
class PortalPriceUploadTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->seed([SellerPackageSeeder::class, PortalSeeder::class]);
        $this->admin = User::factory()->superAdmin()->withTwoFactor()->create();
    }

    private function upload(string $csv, string $name = 'prices.csv'): TestResponse
    {
        return $this->actingAs($this->admin)->post('/admin/private-selling/portal-prices/import', ['file' => UploadedFile::fake()->createWithContent($name, $csv)], ['Accept' => 'application/json']);
    }

    public function test_hq_downloads_the_prices_edits_them_and_uploads_them_back_with_a_preview(): void
    {
        PortalPrice::query()->create(['portal_key' => 'domain', 'postcode_from' => 4000, 'postcode_to' => 4999, 'amount_cents' => 25000]);
        $csv = $this->actingAs($this->admin)->get('/admin/private-selling/portal-prices/download')->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="portal-prices.csv"')->getContent();
        $this->assertStringContainsString('portal,postcode_from,postcode_to,asking_price_from,asking_price_to,package,price_before_gst,note', (string) $csv);
        $this->assertStringContainsString('Domain,4000,4999,,,,250.00', (string) $csv);

        $this->upload("Portal,Postcode from,Postcode to,Asking price from,Asking price to,Package,Price before GST,Note\n"
            ."Domain,4000,4999,,\"\$1,000,000\",,\$275.50,Brisbane\n"
            ."homely,,,,,plus,99,\n"
            ."Nowhere,,,,,,10,\n"
            ."Domain,4999,4000,,,,abc,\n")
            ->assertOk()
            ->assertJsonPath('rows.0', ['portal_key' => 'domain', 'postcode_from' => 4000, 'postcode_to' => 4999, 'price_from' => null, 'price_to' => 1000000, 'package_slug' => null, 'amount_cents' => 27550, 'note' => 'Brisbane'])
            ->assertJsonPath('rows.1.portal_key', 'homely')
            ->assertJsonPath('rows.1.package_slug', 'plus')
            ->assertJsonPath('errors.0.line', 4)
            ->assertJsonPath('errors.1.line', 5)
            ->assertJsonCount(2, 'rows');
        $this->assertStringContainsString('"Nowhere" is not one of the extra portals', (string) $this->upload("portal,price_before_gst\nNowhere,10\n")->json('errors.0.message'));
        $this->assertSame(1, PortalPrice::query()->count()); // reading a file saves nothing
        $this->upload("name,amount\nx,1\n")->assertJsonPath('errors.0.message', 'The first row must have the column names from the downloaded file. Missing: portal, price_before_gst.');
    }

    public function test_only_super_admins_upload_check_and_decide(): void
    {
        $support = User::factory()->support()->withTwoFactor()->create();
        $this->actingAs($support)->post('/admin/private-selling/portal-prices/check')->assertForbidden();
        $this->actingAs($support)->put('/admin/private-selling/portal-price-pages', ['pages' => []])->assertForbidden();
    }

    public function test_the_ai_check_suggests_only_what_the_price_page_says_and_hq_accepts_or_ignores(): void
    {
        $row = PortalPrice::query()->create(['portal_key' => 'domain', 'amount_cents' => 25000]);
        $this->actingAs($this->admin)->put('/admin/private-selling/portal-price-pages', ['pages' => ['domain' => 'https://prices.example.com/private', 'homely' => '']])->assertSessionHasNoErrors();
        $this->assertSame('https://prices.example.com/private', Portal::query()->where('key', 'domain')->value('price_page_url'));
        $this->assertTrue(Demo::mayReach('GET', 'prices.example.com')); // reading it is allowed on the demo
        $this->assertFalse(Demo::mayReach('POST', 'prices.example.com'));

        Http::fake(['prices.example.com/*' => Http::response('<html><script>x</script><h1>Sell privately</h1><p>Standard listing: $297 including GST for 60 days.</p></html>')]);
        $ai = new FakeAiClient;
        $this->app->instance(AiClient::class, $ai);
        $ai->push(json_encode(['suggestions' => [
            ['row' => $row->id, 'price' => 297, 'includes_gst' => true, 'covers' => 'Standard listing, 60 days', 'quote' => 'Standard listing: $297 including GST for 60 days.'],
            ['row' => null, 'price' => 50, 'includes_gst' => false, 'covers' => 'Made up', 'quote' => 'Premier listing $50'], // not on the page
        ], 'note' => 'One price.']));

        $this->actingAs($this->admin)->postJson('/admin/private-selling/portal-prices/check')->assertOk()
            ->assertJsonPath('checked', ['Domain'])->assertJsonPath('suggested', 1);
        $this->assertStringContainsString('Standard listing: $297 including GST', $ai->calls[0]['content'][0]['text']);
        $this->assertStringNotContainsString('<script>', $ai->calls[0]['content'][0]['text']);

        $this->actingAs($this->admin)->get('/admin/private-selling/portals')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('suggestions.0.suggested_cents', 27000) // $297 with GST is $270 before GST
            ->where('suggestions.0.current_cents', 25000)
            ->where('suggestions.0.quote', 'Standard listing: $297 including GST for 60 days.')
            ->has('suggestions', 1)
            ->where('priceable.0.price_page_url', 'https://prices.example.com/private')
            ->whereNot('priceable.0.checked', null));
        $this->assertSame(25000, $row->refresh()->amount_cents); // nothing changes by itself

        $id = (int) DB::table('portal_price_suggestions')->value('id');
        $this->actingAs($this->admin)->post("/admin/private-selling/portal-price-suggestions/{$id}/accept")->assertRedirect();
        $this->assertSame(27000, $row->refresh()->amount_cents);
        $this->actingAs($this->admin)->post("/admin/private-selling/portal-price-suggestions/{$id}/ignore")->assertNotFound();
    }

    public function test_hq_is_reminded_monthly_to_check_the_prices(): void
    {
        Notification::fake();
        $this->artisan('soldly:portal-prices:remind')->assertSuccessful();
        Notification::assertNothingSent(); // no prices yet

        PortalPrice::query()->create(['portal_key' => 'domain', 'amount_cents' => 25000]);
        $this->artisan('soldly:portal-prices:remind')->assertSuccessful();
        Notification::assertSentTo($this->admin, PortalPricesToCheck::class, fn (PortalPricesToCheck $n) => $n->lines === ['Domain: never checked.']);
    }
}
