<?php

namespace Tests\Feature\Compliance;

use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Events\OrderPaid;
use App\Domain\Billing\Models\Order;
use App\Domain\Compliance\ComplianceChecklist;
use App\Domain\Compliance\Contracts\ContractNotice;
use App\Domain\Compliance\Contracts\ContractOrder;
use App\Domain\Compliance\Contracts\ContractPartnerLink;
use App\Domain\Compliance\Models\ComplianceItem;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Review\ListingChecks;
use App\Domain\Listing\Review\ListingReview;
use App\Domain\Listing\Review\Notifications\ListingHeldForContract;
use App\Domain\Listing\Review\ReviewStatus;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Seller\Checkout\SellerCheckout;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 17.1: the contract of sale bundle, prepared by the partner conveyancer. */
class ContractBundleTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        Storage::fake('local');
        Notification::fake();
        $this->seed([AgencyPlanSeeder::class, SellerPackageSeeder::class]);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->seller = User::factory()->create(['name' => 'Sam Seller', 'email' => 'sam@example.test', 'phone' => '0412 000 111']);
    }

    /** @param  array<string, mixed>  $attributes */
    private function listing(array $attributes = []): Listing
    {
        return Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'state' => 'NSW', 'property_type' => 'house',
            'street_number' => '12', 'street_name' => 'Harbour St', 'suburb_name' => 'Manly', 'postcode' => '2095', 'status' => ListingStatus::Draft, ...$attributes]);
    }

    private function partner(?string $email = 'jobs@wesgelong.test'): void
    {
        app(Settings::class)->set('contracts.partner_email', $email ?? '');
    }

    private function paidOrder(Listing $listing): Order
    {
        $order = Order::query()->create(['kind' => OrderKind::SellerPackage, 'user_id' => $this->seller->id, 'listing_id' => $listing->id, 'buyer_name' => 'Sam',
            'buyer_email' => $this->seller->email, 'subtotal_cents' => 66000, 'total_cents' => 66000, 'gst_cents' => 6000]);
        $order->items()->create(['description' => 'Contract of sale (NSW)', 'unit_price_cents' => 66000, 'total_cents' => 66000, 'is_addon' => true,
            'seller_package_id' => SellerPackage::query()->whereNull('storefront_id')->where('slug', 'contract')->value('id')]);
        OrderPaid::dispatch($order);

        return $order;
    }

    /** The partner's private link, from the email they were sent. */
    private function link(): string
    {
        $url = '';
        Notification::assertSentTo(new AnonymousNotifiable, ContractPartnerLink::class, function (ContractPartnerLink $n, array $channels, AnonymousNotifiable $to) use (&$url) {
            $url = $n->url;

            return ($to->routes['mail'] ?? null) === 'jobs@wesgelong.test';
        });

        return (string) parse_url($url, PHP_URL_PATH);
    }

    private function openAsPartner(string $path): void
    {
        $code = null;
        Mail::shouldReceive('raw')->once()->andReturnUsing(function (string $text) use (&$code) {
            preg_match('/\d{6}/', $text, $m);
            $code = $m[0];
        });
        $this->post("{$path}/code")->assertSessionHas('status');
        $this->post("{$path}/verify", ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post("{$path}/verify", ['code' => $code])->assertSessionHasNoErrors();
    }

    public function test_it_is_available_soon_until_the_partner_has_an_email_and_priced_by_state(): void
    {
        $nsw = $this->listing();
        $vic = $this->listing(['state' => 'VIC']);
        $checkout = app(SellerCheckout::class);
        $nsw->forceFill(['seller_package_id' => SellerPackage::query()->whereNull('storefront_id')->where('slug', 'essentials')->value('id')])->save();

        $this->assertSame('Wes Gelong', app(Settings::class)->string('contracts.partner_name'));
        $this->actingAs($this->seller)->get("/seller/listings/{$nsw->public_id}/package")
            ->assertInertia(fn (AssertableInertia $page) => $page->where('addons', fn ($addons) => collect($addons)->firstWhere('slug', 'contract')['available'] === false));
        try {
            $checkout->quote($nsw, null, ['contract'], null);
            $this->fail('Ordering should wait for the partner.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('coming soon', (string) collect($e->errors())->flatten()->first());
        }

        $this->partner();
        $quote = $checkout->quote($nsw, null, ['contract'], null);
        $this->assertSame(66000, $quote['total']);
        $this->assertSame('Contract of sale, prepared for you (NSW)', $quote['lines'][0][0]);
        app(Settings::class)->set('contracts.prices_cents', [...(array) config('settings.contracts.prices_cents'), 'NSW' => 59900]);
        $this->assertSame(59900, $checkout->quote($nsw, null, ['contract'], null)['total']);

        $this->actingAs($this->seller)->get("/seller/listings/{$vic->public_id}/contract")->assertInertia(fn (AssertableInertia $page) => $page
            ->component('listing/contract')->where('bundle.label', 'Section 32 vendor statement and contract of sale')->where('bundle.price_cents', 79000)
            ->where('available', true)->where('partner', 'Wes Gelong')->where('contract', null));
    }

    public function test_from_payment_to_ready_the_held_listing_goes_live_by_itself(): void
    {
        $this->partner();
        $listing = $this->listing(['status' => ListingStatus::PendingApproval]);
        $pool = ComplianceItem::query()->where('listing_id', $listing->id)->where('rule', 'nsw_pool')->first()
            ?? app(ComplianceChecklist::class)->sync($listing)->get('nsw_pool');
        $pool?->forceFill(['status' => 'not_applicable', 'reason' => 'No pool'])->save();
        $this->paidOrder($listing);

        $contract = ContractOrder::query()->sole();
        $this->assertSame(['needs_details', 'NSW', 'Wes Gelong', 'jobs@wesgelong.test'], [$contract->status, $contract->state, $contract->partner_name, $contract->partner_email]);
        Notification::assertSentTo($this->seller, ContractNotice::class, fn (ContractNotice $n) => $n->subject === 'Your contract: one more step');
        Notification::assertNothingSentTo(new AnonymousNotifiable);

        // The reviewer approves: it waits only for the contract.
        $review = ListingReview::query()->create(['listing_id' => $listing->id, 'status' => ReviewStatus::Pending, 'checks' => app(ListingChecks::class)->run($listing), 'submitted_at' => now(), 'due_at' => now()->addDay()]);
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->post("/admin/approvals/{$review->id}/approve")->assertSessionHasNoErrors();
        $this->assertSame(ListingStatus::PendingApproval, $listing->refresh()->status);
        $this->assertNotNull($review->refresh()->held_for_contract_at);
        Notification::assertSentTo($this->seller, ListingHeldForContract::class);

        // The seller gives the owners; the partner gets the link.
        $base = "/seller/listings/{$listing->public_id}/contract";
        $this->actingAs($this->seller)->put($base, ['owners' => ['', ' ']])->assertSessionHasErrors('owners');
        $this->actingAs($this->seller)->put($base, ['owners' => ['Samuel  Seller', 'Jo Seller', ''], 'title_reference' => 'Lot 12 DP 34567', 'notes' => 'Dishwasher stays.'])
            ->assertSessionHasNoErrors();
        $contract->refresh();
        $this->assertSame(['ordered', ['Samuel Seller', 'Jo Seller']], [$contract->status, $contract->owners]);
        $this->assertNotNull($contract->due_at);
        $path = $this->link();
        $this->assertMatchesRegularExpression('#^/contracts/[A-Za-z0-9]{40}$#', $path);

        // The partner opens it with an emailed code, then uploads.
        auth()->logout();
        $this->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('contracts/partner')->where('verified', false)->where('property', null));
        $this->post("{$path}/documents", ['item' => 1, 'file' => UploadedFile::fake()->createWithContent('c.pdf', "%PDF-1.7\nx")])->assertForbidden();
        $this->openAsPartner($path);
        $page = $this->get($path)->assertInertia(fn (AssertableInertia $page) => $page->where('verified', true)
            ->where('property.owners', ['Samuel Seller', 'Jo Seller'])->where('property.title_reference', 'Lot 12 DP 34567')->where('property.seller.email', 'sam@example.test')
            ->has('items', 1)->where('items.0.rule', 'nsw_contract')->where('items.0.done', false));
        $item = (int) $page->viewData('page')['props']['items'][0]['item'];

        $this->post("{$path}/start")->assertSessionHas('status');
        $this->assertSame('in_progress', $contract->refresh()->status);
        $this->post("{$path}/documents", ['item' => $item, 'file' => UploadedFile::fake()->createWithContent('contract.pdf', "%PDF-1.7\ncontract")])->assertSessionHasNoErrors();

        $this->assertSame('ready', $contract->refresh()->status);
        $this->assertSame('done', ComplianceItem::query()->findOrFail($item)->status);
        $this->assertSame(ListingStatus::Active, $listing->refresh()->status); // live, no extra step
        $this->assertSame(ReviewStatus::Approved, $review->refresh()->status);
        Notification::assertSentTo($this->seller, ContractNotice::class, fn (ContractNotice $n) => $n->subject === 'Your contract is ready' && str_contains(implode(' ', $n->lines), 'now live'));

        // The seller can't change details once the conveyancer has finished.
        $this->actingAs($this->seller)->put($base, ['owners' => ['Someone Else']])->assertNotFound();
    }

    public function test_the_admin_sets_the_partner_and_resends_links_and_other_people_are_kept_out(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->put('/admin/pricing/contracts', ['partner_name' => 'Wes Gelong Conveyancing', 'partner_email' => 'not-an-email', 'prices_cents' => ['NSW' => 60000]])
            ->assertSessionHasErrors('partner_email');
        $this->actingAs($admin)->put('/admin/pricing/contracts', ['partner_name' => 'Wes Gelong Conveyancing', 'partner_email' => 'jobs@wesgelong.test', 'prices_cents' => ['NSW' => 60000, 'VIC' => 70000]])
            ->assertSessionHasNoErrors();
        $this->assertSame(['Wes Gelong Conveyancing', 60000, 0], [app(Settings::class)->string('contracts.partner_name'), app(Settings::class)->get('contracts.prices_cents')['NSW'], app(Settings::class)->get('contracts.prices_cents')['QLD']]);

        $listing = $this->listing();
        $this->paidOrder($listing);
        $contract = ContractOrder::query()->sole();
        $this->assertSame('Wes Gelong Conveyancing', $contract->partner_name);
        $this->actingAs($this->seller)->put("/seller/listings/{$listing->public_id}/contract", ['owners' => ['Sam Seller']]);
        $first = $this->link();

        $this->actingAs($admin)->get('/admin/pricing')->assertInertia(fn (AssertableInertia $page) => $page->where('contracts.orders.0.status', 'ordered'));
        $this->actingAs($admin)->post("/admin/contracts/{$contract->id}/resend")->assertSessionHas('status', 'contract-link-sent');
        $this->get($first)->assertNotFound(); // the old link stops working

        $this->actingAs(User::factory()->create())->get("/seller/listings/{$listing->public_id}/contract")->assertForbidden();
        $this->actingAs($this->seller)->post("/admin/contracts/{$contract->id}/resend")->assertForbidden();
        $this->get('/contracts/'.str_repeat('a', 40))->assertNotFound();
    }

    public function test_a_second_payment_event_does_not_order_twice_and_other_add_ons_order_nothing(): void
    {
        $this->partner();
        $listing = $this->listing();
        $order = $this->paidOrder($listing);
        OrderPaid::dispatch($order);
        $this->assertSame(1, ContractOrder::query()->count());

        $other = Order::query()->create(['kind' => OrderKind::SellerPackage, 'user_id' => $this->seller->id, 'listing_id' => $listing->id, 'buyer_name' => 'Sam',
            'buyer_email' => $this->seller->email, 'subtotal_cents' => 4900, 'total_cents' => 4900, 'gst_cents' => 445]);
        $other->items()->create(['description' => 'E-signing', 'unit_price_cents' => 4900, 'total_cents' => 4900, 'is_addon' => true,
            'seller_package_id' => SellerPackage::query()->whereNull('storefront_id')->where('slug', 'e-signing')->value('id')]);
        OrderPaid::dispatch($other);
        $this->assertSame(1, ContractOrder::query()->count());
    }
}
