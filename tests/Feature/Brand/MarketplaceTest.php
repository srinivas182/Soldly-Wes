<?php

namespace Tests\Feature\Brand;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Billing\Stripe\WebhookSignature;
use App\Domain\Identity\Area;
use App\Domain\Identity\AreaResolver;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Marketing\Marketplace\TemplateLibrary;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Models\MarketingTemplate;
use App\Domain\Marketing\Models\TemplateDesigner;
use App\Domain\Marketing\Models\TemplatePurchase;
use App\Domain\Marketing\Notifications\DesignerNews;
use App\Domain\Marketing\Notifications\TemplateTaxInvoice;
use App\Domain\Marketing\Templates\Templates;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class MarketplaceTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_test';

    private Agency $agency;

    private User $principal;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'services.stripe.secret' => 'sk_test_123', 'services.stripe.webhook_secrets' => [self::SECRET],
            'soldly.legal.entity_name' => 'SoldSolo Pty Ltd', 'soldly.legal.abn' => '12 345 678 901', 'soldly.legal.gst_registered' => true]);
        Storage::fake('public');
        Storage::fake('local');
        Notification::fake();
        $this->seed(AgencyPlanSeeder::class);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'status' => AgencyStatus::Active]);
        AgencySubscription::query()->create(['agency_id' => $this->agency->id, 'agency_plan_id' => AgencyPlan::query()->where('slug', 'pro')->value('id'), 'interval' => BillingInterval::Month, 'status' => SubscriptionStatus::Active]);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour Realty', 'slug' => 'harbour']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->admin = User::factory()->superAdmin()->withTwoFactor()->create();
        Http::fake([
            'api.stripe.com/v1/accounts/*' => Http::response(['id' => 'acct_designer', 'payouts_enabled' => true, 'details_submitted' => true, 'capabilities' => ['transfers' => 'active']]),
            'api.stripe.com/v1/accounts' => Http::response(['id' => 'acct_designer']),
            'api.stripe.com/v1/account_links' => Http::response(['url' => 'https://connect.stripe.test/onboard']),
            'api.stripe.com/v1/checkout/sessions/*' => fn () => Http::response(['id' => 'cs_tpl', 'payment_status' => 'paid', 'payment_intent' => 'pi_tpl']),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_tpl', 'url' => 'https://checkout.stripe.test/cs_tpl']),
            'api.stripe.com/v1/refunds' => Http::response(['id' => 're_tpl']),
        ]);
    }

    private function listingWithPhoto(): Listing
    {
        $listing = Listing::factory()->create(['agency_id' => $this->agency->id, 'status' => ListingStatus::Active, 'price_max' => null]);
        $im = imagecreatetruecolor(1600, 1200);
        ob_start();
        imagejpeg($im);
        $path = "listings/{$listing->public_id}/p1/large.jpg";
        app(MediaStore::class)->put($path, (string) ob_get_clean(), 'image/jpeg');
        ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => MediaType::Photo, 'path' => $path, 'variant_paths' => ['large' => $path], 'position' => 1, 'is_hero' => true]);

        return $listing;
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function webhook(string $type, array $object, string $id): TestResponse
    {
        $payload = json_encode(['id' => $id, 'type' => $type, 'data' => ['object' => $object]], JSON_THROW_ON_ERROR);

        return $this->call('POST', 'http://localhost/webhooks/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => WebhookSignature::sign($payload, self::SECRET), 'CONTENT_TYPE' => 'application/json'], $payload);
    }

    public function test_agencies_preview_add_and_rate_soldly_library_templates(): void
    {
        $this->listingWithPhoto();
        $this->actingAs($this->principal)->get('/agency/marketing/library')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/marketing/library')->has('templates', 11)->where('hasListing', true)
            ->where('templates.0.price_cents', 0)->where('templates.0.installed', false));
        $coastal = MarketingTemplate::query()->where('name', 'Coastal')->firstOrFail();
        $this->actingAs($this->principal)->get('/agency/marketing/library?kind=social')->assertInertia(fn (AssertableInertia $page) => $page->has('templates', 2));

        // Library templates aren't choosable until added, but can be previewed on the agency's listing.
        $this->assertNull(app(Templates::class)->available($this->agency)->whereKey($coastal->id)->first());
        $this->actingAs($this->principal)->get("/agency/marketing/templates/{$coastal->id}/preview")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->principal)->post("/agency/marketing/library/{$coastal->id}/rate", ['rating' => 5])->assertSessionHasErrors('rating');

        $this->actingAs($this->principal)->post("/agency/marketing/library/{$coastal->id}/add")->assertSessionHasNoErrors();
        $this->actingAs($this->principal)->post('/agency/marketing/templates/choices', ['kind' => 'brochure', 'moment' => 'any', 'template_id' => $coastal->id])->assertSessionHasNoErrors();
        $this->actingAs($this->principal)->post("/agency/marketing/library/{$coastal->id}/rate", ['rating' => 4, 'comment' => 'Clean'])->assertSessionHasNoErrors();
        $this->actingAs($this->principal)->get('/agency/marketing/library?kind=brochure')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('templates', fn ($t) => collect($t)->firstWhere('name', 'Coastal')['installed'] === true && collect($t)->firstWhere('name', 'Coastal')['rating'] == 4
                && collect($t)->firstWhere('name', 'Coastal')['installs'] === 1));
    }

    public function test_a_designer_applies_builds_and_sells_a_template_that_an_agency_buys_and_soldly_refunds(): void
    {
        $dee = User::factory()->create(['name' => 'Dee Designer', 'email' => 'dee@studio.test']);
        $this->assertNotContains(Area::Designer, app(AreaResolver::class)->available($dee));
        $this->actingAs($dee)->get('/designer')->assertForbidden();
        $this->actingAs($dee)->post('/designer/apply', ['business_name' => 'Dee Studio', 'about' => 'Ten years designing for property brands.', 'agree' => true, 'website' => 'https://dee.test'])
            ->assertRedirect('/designer');
        $designer = TemplateDesigner::query()->where('user_id', $dee->id)->firstOrFail();
        $this->assertContains(Area::Designer, app(AreaResolver::class)->available($dee));
        $this->actingAs($dee)->post('/designer/templates', ['kind' => 'brochure', 'name' => 'Linen', 'description' => 'Soft and calm.', 'price' => 49])->assertSessionHasErrors('designer');

        // SoldSolo approves; the designer is told.
        $this->actingAs($this->admin)->get('/admin/templates')->assertInertia(fn (AssertableInertia $page) => $page->component('areas/admin/templates')->where('designers.0.status', 'applied'));
        $this->actingAs($this->admin)->post("/admin/designers/{$designer->id}", ['status' => 'approved'])->assertSessionHasNoErrors();
        Notification::assertSentTo($dee, DesignerNews::class);

        // Build a paid template on the sample brands and listings.
        $this->actingAs($dee)->post('/designer/templates', ['kind' => 'brochure', 'name' => 'Linen', 'description' => 'Soft and calm.', 'style' => 'Minimal', 'price' => 49])->assertRedirect();
        $linen = MarketingTemplate::query()->where('designer_id', $designer->id)->firstOrFail();
        $this->assertSame(4900, $linen->price_cents);
        $this->actingAs($dee)->get("/designer/templates/{$linen->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/marketing/template-editor')->where('area', 'designer')->has('samples', 3));
        $layout = ['preset' => 'photo_led', 'slots' => ['description', 'features'], 'colours' => ['band' => 'secondary']];
        foreach (['harbour', 'coastal', 'paper'] as $brand) {
            $this->actingAs($dee)->get("/designer/templates/{$linen->id}/preview?".http_build_query(['layout' => json_encode($layout), 'brand' => $brand, 'listing' => 'unit']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
        $this->actingAs($dee)->put("/designer/templates/{$linen->id}", ['name' => 'Linen', 'layout' => $layout, 'price' => 49])->assertSessionHasNoErrors();

        // A paid template needs payouts first.
        $this->actingAs($dee)->post("/designer/templates/{$linen->id}/submit")->assertSessionHasErrors('price');
        $this->actingAs($dee)->post('/designer/payouts')->assertRedirect('https://connect.stripe.test/onboard');
        $this->assertSame('acct_designer', $designer->refresh()->stripe_account_id);
        $this->webhook('account.updated', ['id' => 'acct_designer', 'payouts_enabled' => true, 'details_submitted' => true, 'capabilities' => ['transfers' => 'active']], 'evt_acct')->assertOk();
        $this->assertTrue($designer->refresh()->canSellPaid());

        $this->actingAs($dee)->post("/designer/templates/{$linen->id}/submit")->assertSessionHasNoErrors();
        $this->assertSame('in_review', $linen->refresh()->status);
        $this->actingAs($dee)->put("/designer/templates/{$linen->id}", ['name' => 'Changed', 'layout' => $layout])->assertSessionHasErrors('template');

        // Not in the library until published.
        $this->actingAs($this->principal)->post("/agency/marketing/library/{$linen->id}/buy")->assertNotFound();
        $this->actingAs($this->admin)->get("/admin/templates/{$linen->id}/preview?brand=paper&listing=house")->assertOk();
        $this->actingAs($this->admin)->post("/admin/templates/{$linen->id}/review", ['decision' => 'decline'])->assertSessionHasErrors('note');
        $this->actingAs($this->admin)->post("/admin/templates/{$linen->id}/review", ['decision' => 'publish'])->assertSessionHasNoErrors();

        // An agency buys it: the designer's share goes to their account with the payment.
        $this->actingAs($this->principal)->post("/agency/marketing/library/{$linen->id}/add")->assertSessionHasErrors('template');
        $this->actingAs($this->principal)->post("/agency/marketing/library/{$linen->id}/buy")->assertRedirect('https://checkout.stripe.test/cs_tpl');
        Http::assertSent(fn (ClientRequest $r) => str_ends_with($r->url(), '/v1/checkout/sessions') && $r['payment_intent_data']['application_fee_amount'] == 1960
            && $r['payment_intent_data']['transfer_data']['destination'] === 'acct_designer' && $r['line_items'][0]['price_data']['unit_amount'] == 5390); // $49 + GST; the designer's 70% is of the price before GST (Sprint 38.6)
        $purchase = TemplatePurchase::query()->firstOrFail();
        $this->assertSame(3430, $purchase->designer_cents);
        $this->assertSame(490, $purchase->gst_cents);

        $this->actingAs($this->principal)->get('/agency/marketing/library/return?session_id=cs_tpl')->assertRedirect('/agency/marketing/library')->assertSessionHas('status');
        $purchase->refresh();
        $this->assertSame('paid', $purchase->status);
        $this->assertSame('pi_tpl', $purchase->stripe_payment_intent);
        $this->assertNotNull($purchase->invoice_number);
        $this->assertTrue(app(TemplateLibrary::class)->owns($this->agency, $linen));
        Notification::assertSentTo($this->principal, TemplateTaxInvoice::class, fn (TemplateTaxInvoice $n) => str_contains(implode(' ', $n->toMail($this->principal)->introLines), '$53.90 including GST of $4.90'));
        // The webhook arriving afterwards changes nothing.
        $this->webhook('checkout.session.completed', ['id' => 'cs_tpl', 'mode' => 'payment', 'payment_status' => 'paid', 'payment_intent' => 'pi_tpl', 'metadata' => ['template_purchase_id' => (string) $purchase->id]], 'evt_cs')->assertOk();
        Notification::assertSentToTimes($this->principal, TemplateTaxInvoice::class, 1);
        $this->actingAs($this->principal)->post("/agency/marketing/library/{$linen->id}/buy")->assertSessionHasErrors('template');

        $this->actingAs($dee)->get('/designer')->assertInertia(fn (AssertableInertia $page) => $page->where('earned_cents', 3430)->where('templates.0.installs', 1));

        // The agency uses it, then SoldSolo refunds: the transfer and fee are reversed and it leaves the agency.
        $this->actingAs($this->principal)->post('/agency/marketing/templates/choices', ['kind' => 'brochure', 'moment' => 'any', 'template_id' => $linen->id])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/admin/template-purchases/{$purchase->id}/refund")->assertSessionHasNoErrors();
        Http::assertSent(fn (ClientRequest $r) => str_ends_with($r->url(), '/v1/refunds') && $r['reverse_transfer'] === 'true' && $r['refund_application_fee'] === 'true' && $r['payment_intent'] === 'pi_tpl');
        $this->assertSame('refunded', $purchase->refresh()->status);
        $this->assertFalse(app(TemplateLibrary::class)->owns($this->agency, $linen));
        $this->assertNotSame($linen->id, app(Templates::class)->forAgency($this->agency, null, 'brochure')->id);
    }

    public function test_soldly_takes_down_templates_and_suspended_designers_leave_the_library(): void
    {
        $dee = User::factory()->create();
        $designer = TemplateDesigner::query()->create(['user_id' => $dee->id, 'business_name' => 'Dee Studio', 'about' => 'Designs', 'status' => 'approved']);
        $free = MarketingTemplate::query()->create(['owner' => 'designer', 'designer_id' => $designer->id, 'kind' => 'social', 'name' => 'Sunrise', 'layout' => ['preset' => 'photo'], 'status' => 'published', 'published_at' => now()]);
        $this->actingAs($this->principal)->post("/agency/marketing/library/{$free->id}/add")->assertSessionHasNoErrors();
        $this->actingAs($this->principal)->post('/agency/marketing/templates/choices', ['kind' => 'social', 'moment' => 'sold', 'template_id' => $free->id])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->post("/admin/designers/{$designer->id}", ['status' => 'suspended'])->assertSessionHasErrors('reason');
        $this->actingAs($this->admin)->post("/admin/designers/{$designer->id}", ['status' => 'suspended', 'reason' => 'Copied work'])->assertSessionHasNoErrors();
        $this->actingAs($this->principal)->get('/agency/marketing/library?kind=social')->assertInertia(fn (AssertableInertia $page) => $page->has('templates', 2));
        $this->actingAs($dee)->post('/designer/templates', ['kind' => 'brochure', 'name' => 'More', 'description' => 'x', 'price' => 0])->assertSessionHasErrors('designer');

        $this->actingAs($this->admin)->post("/admin/templates/{$free->id}/review", ['decision' => 'take_down', 'note' => 'Uses a trademarked logo'])->assertSessionHasNoErrors();
        $this->assertSame('removed', $free->refresh()->status);
        $this->assertSame(0, DB::table('agency_template_choices')->where('marketing_template_id', $free->id)->count());

        // Only SoldSolo staff review; designers only see their own templates.
        $this->actingAs($this->principal)->get('/admin/templates')->assertForbidden();
        $other = User::factory()->create();
        $otherDesigner = TemplateDesigner::query()->create(['user_id' => $other->id, 'business_name' => 'Other', 'about' => 'x', 'status' => 'approved']);
        $theirs = MarketingTemplate::query()->create(['owner' => 'designer', 'designer_id' => $otherDesigner->id, 'kind' => 'sign', 'name' => 'Theirs', 'layout' => [], 'status' => 'draft']);
        $this->actingAs($dee)->get("/designer/templates/{$theirs->id}")->assertNotFound();
    }
}
