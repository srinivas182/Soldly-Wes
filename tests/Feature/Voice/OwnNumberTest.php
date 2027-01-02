<?php

declare(strict_types=1);

namespace Tests\Feature\Voice;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Payments;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Voice\Models\ListingPhoneLine;
use App\Domain\Voice\Notifications\OwnNumberReady;
use App\Domain\Voice\PrivateLines;
use App\Models\User;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 73.3: the shared number with a code for every private listing; a number of its own is a paid add-on. */
class OwnNumberTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'inertia.ssr.enabled' => false,
            'messaging.twilio.account_sid' => 'ACtest', 'messaging.twilio.auth_token' => 'secret', 'messaging.twilio.base_url' => 'https://api.twilio.test',
            'messaging.twilio.sms_from' => '+61400000000', 'messaging.voice.shared_number' => '+61480111222', 'messaging.voice.bundle_sid' => 'BU1',
        ]);
        Notification::fake();
        Queue::fake();
        Http::fake([
            'https://api.twilio.test/*/AvailablePhoneNumbers/AU/Mobile.json*' => Http::response(['available_phone_numbers' => [['phone_number' => '+61481777888']]]),
            'https://api.twilio.test/*/IncomingPhoneNumbers.json' => Http::response(['sid' => 'PN7', 'phone_number' => '+61481777888'], 201),
            '*' => Http::response(['sid' => 'SM1', 'status' => 'queued']),
        ]);
        $this->app->instance(AiClient::class, new FakeAiClient);
        $this->travelTo(Carbon::parse('2027-01-04 10:00', 'Australia/Sydney'));
        $this->seed(SellerPackageSeeder::class);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']); // checkout needs it
        $this->seller = User::factory()->create(['name' => 'Kate Seller', 'phone' => '0412 000 111', 'signed_up_as' => 'seller']);
    }

    private function listing(array $attributes = []): Listing
    {
        $package = SellerPackage::query()->whereNull('storefront_id')->where('slug', 'plus')->firstOrFail();

        return Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'street_number' => '7',
            'street_name' => 'Elm Court', 'suburb_name' => 'Seaview', 'state' => 'NSW', 'seller_package_id' => $package->id, 'privacy_consent_at' => now(), ...$attributes]);
    }

    private function buyOwnNumber(Listing $listing): void
    {
        $addon = SellerPackage::query()->whereNull('storefront_id')->where('slug', PrivateLines::OWN_NUMBER)->firstOrFail();
        $order = Order::query()->create(['public_id' => strtolower((string) Str::ulid()), 'kind' => OrderKind::SellerPackage, 'status' => OrderStatus::Pending,
            'listing_id' => $listing->id, 'user_id' => $this->seller->id, 'buyer_name' => 'Kate', 'buyer_email' => 'kate@example.com',
            'subtotal_cents' => $addon->price_cents, 'discount_cents' => 0, 'total_cents' => $addon->price_cents, 'gst_cents' => 0]);
        $order->items()->create(['seller_package_id' => $addon->id, 'description' => $addon->name, 'quantity' => 1, 'unit_price_cents' => $addon->price_cents, 'total_cents' => $addon->price_cents, 'is_addon' => true]);
        app(Payments::class)->markPaid($order, 'pi_own', 'card');
    }

    public function test_every_private_listing_gets_the_shared_number_with_a_code_and_no_number_is_bought(): void
    {
        $line = app(PrivateLines::class)->setUp($this->listing());
        $this->assertSame(['shared', '+61480111222', 'twilio'], [$line?->kind, $line?->number, $line?->provider]);
        $this->assertMatchesRegularExpression('/^\d{4}$/', (string) $line?->code);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'IncomingPhoneNumbers'));
    }

    public function test_the_seller_is_offered_an_own_number_and_buying_it_moves_the_listing_to_one(): void
    {
        $listing = $this->listing();
        $line = app(PrivateLines::class)->setUp($listing);
        $this->actingAs($this->seller)->get('/seller')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('listings.0.private_number.own_number.name', 'Your own phone number')
            ->where('listings.0.private_number.own_number.price_cents', 2900)
            ->where('listings.0.private_number.own_number.url', "/seller/listings/{$listing->public_id}/package?addon=own-number"));
        $this->actingAs($this->seller)->get("/seller/listings/{$listing->public_id}/package")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('addons', fn ($addons) => collect($addons)->contains('slug', 'own-number')));

        $this->buyOwnNumber($listing);
        $line = $line?->refresh();
        $this->assertSame(['dedicated', '+61481777888', null, 'PN7'], [$line?->kind, $line?->number, $line?->code, $line?->twilio_sid]);
        Notification::assertSentTo($this->seller, OwnNumberReady::class, fn (OwnNumberReady $n) => $n->number === '0481 777 888');

        // Bought: no longer offered, and checkout refuses it.
        $this->actingAs($this->seller)->get('/seller')->assertInertia(fn (AssertableInertia $p) => $p->where('listings.0.private_number.own_number', null));
        $this->actingAs($this->seller)->get("/seller/listings/{$listing->public_id}/package")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('addons', fn ($addons) => ! collect($addons)->contains('slug', 'own-number')));
        $this->actingAs($this->seller)->post("/seller/listings/{$listing->public_id}/checkout", ['addons' => ['own-number']])->assertSessionHasErrors(['addons' => 'This listing already has a number of its own.']);
    }

    public function test_bought_before_going_live_it_starts_with_its_own_number_and_hq_sets_the_price(): void
    {
        $listing = $this->listing(['status' => ListingStatus::Draft]);
        $this->buyOwnNumber($listing);
        $this->assertNull(ListingPhoneLine::query()->where('listing_id', $listing->id)->first());
        $listing->forceFill(['status' => ListingStatus::Active])->save();
        $line = app(PrivateLines::class)->setUp($listing);
        $this->assertSame(['dedicated', '+61481777888'], [$line?->kind, $line?->number]);

        $addon = SellerPackage::query()->whereNull('storefront_id')->where('slug', PrivateLines::OWN_NUMBER)->firstOrFail();
        $this->actingAs(User::factory()->superAdmin()->withTwoFactor()->create())->put("/admin/pricing/packages/{$addon->id}", [
            'name' => $addon->name, 'summary' => $addon->summary, 'price' => 19, 'billing_note' => $addon->billing_note, 'features' => $addon->features,
        ])->assertSessionHasNoErrors();
        $this->assertSame(1900, $addon->refresh()->price_cents);
    }

    public function test_agencies_listings_are_not_offered_it(): void
    {
        $this->assertFalse(app(PrivateLines::class)->applies(Listing::factory()->create(['seller_id' => null])));
    }
}
