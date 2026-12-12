<?php

namespace Tests\Feature\Compliance;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Compliance\ComplianceChecklist;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\OfferRoom;
use App\Domain\Offer\Offers;
use App\Domain\Sale\Conveyancers;
use App\Domain\Sale\Models\Sale;
use App\Domain\Sale\Models\SaleMilestone;
use App\Domain\Sale\Models\SaleParty;
use App\Domain\Sale\NetProceeds;
use App\Domain\Sale\Notifications\SaleStepDue;
use App\Domain\Sale\SaleDates;
use App\Domain\Sale\Sales;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Vault\Disclosure;
use App\Domain\Vault\Models\DisclosureLink;
use App\Domain\Vault\Models\DocumentVersion;
use App\Domain\Vault\Vault;
use App\Models\User;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;
use ZipArchive;

class SaleTrackerTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Listing $listing;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        $this->seed(SellerPackageSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-16 10:00', 'Australia/Sydney'));
        $this->seller = User::factory()->create(['name' => 'Sam Seller']);
        $this->listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'state' => 'NSW', 'property_type' => 'house',
            'status' => ListingStatus::Active, 'listed_at' => now()->subWeeks(3), 'price_min' => 1200000, 'price_max' => 1300000,
            'seller_package_id' => SellerPackage::query()->whereNull('storefront_id')->where('slug', 'plus')->value('id')]);
        $this->base = "/seller/listings/{$this->listing->public_id}/legal";
    }

    private function accept(): Offer
    {
        $offer = app(Offers::class)->submit($this->listing, ['price' => 1250000, 'deposit' => 62500, 'settlement_days' => 42, 'conditions' => [['type' => 'finance', 'days' => 21]]],
            ['name' => 'Bea Buyer', 'email' => 'bea@buyer.test', 'phone' => '0412 345 678'], 'web', null, true);
        app(OfferRoom::class)->accept($offer, 'seller', $this->seller);
        $this->artisan('soldly:outbox:dispatch')->assertSuccessful();

        return $offer->refresh();
    }

    private function step(Sale $sale, string $key): SaleMilestone
    {
        return $sale->milestones()->where('key', $key)->firstOrFail();
    }

    private function local(?Carbon $at): ?string
    {
        return $at?->copy()->setTimezone('Australia/Sydney')->format('Y-m-d H:i');
    }

    public function test_a_condition_date_on_a_weekend_moves_to_the_next_business_day(): void
    {
        $this->listing->forceFill(['state' => 'QLD'])->save();
        $this->accept();
        $sale = Sale::query()->sole();

        // Signed Saturday 12 December 2026: 21 days of finance lands on Saturday 2 January 2027 (Sprint 26.4).
        $this->travelTo(Carbon::parse('2026-12-12 16:00', 'Australia/Sydney'));
        app(Sales::class)->update($sale, 'contract_signed', ['done' => true], 'Olivia', 'seller');

        $this->assertSame('2027-01-04 18:00', $this->local($this->step($sale->refresh(), 'finance_approved')->due_at)); // Monday, 5 pm in Brisbane
    }

    public function test_dates_are_worked_out_from_exchange_and_never_overwrite_a_conveyancers(): void
    {
        $this->accept();
        $sale = Sale::query()->sole();
        $sales = app(Sales::class);

        $sales->update($sale, 'contract_signed', ['done' => true], 'Carla', 'conveyancer');
        $this->assertNull($this->step($sale, 'cooling_off_ends')->due_at); // NSW: cooling-off starts at exchange

        $this->travelTo(Carbon::parse('2026-12-17 10:00', 'Australia/Sydney')); // a Thursday
        $sales->update($sale, 'finance_approved', ['due_at' => '2027-01-05'], 'Carla', 'conveyancer');
        $sales->update($sale, 'exchanged', ['done' => true], 'Carla', 'conveyancer');
        $sale->refresh();

        $this->assertSame('2026-12-24 17:00', $this->local($this->step($sale, 'cooling_off_ends')->due_at)); // 5 business days
        $this->assertSame('2026-12-18 17:00', $this->local($this->step($sale, 'deposit_paid')->due_at));
        $this->assertSame('2027-01-05 00:00', $this->local($this->step($sale, 'finance_approved')->due_at)); // set by the conveyancer: kept
        $this->assertSame('2027-01-28 12:00', $this->local($this->step($sale, 'settled')->due_at)); // 42 days
        $this->assertSame('2027-01-20 17:00', $this->local($this->step($sale, 'settlement_booked')->due_at)); // 5 business days before, skipping Australia Day
        $this->assertSame('2027-01-05 00:00', $this->local($this->step($sale, 'unconditional')->due_at)); // the latest condition, as set
        $this->assertSame('2027-01-28', $sale->settlement_due_on?->toDateString());
        $this->assertSame('2026-12-24 17:00', $this->local($sale->cooling_off_ends_at));

        // Business days skip weekends and the state's public holidays.
        $this->assertSame('2026-12-30', SaleDates::addBusinessDays(Carbon::parse('2026-12-24'), 2, 'NSW')->toDateString()); // skips 25 and 28 Dec and the weekend
        $this->assertSame('2027-03-09', SaleDates::addBusinessDays(Carbon::parse('2027-03-05'), 1, 'VIC')->toDateString()); // VIC Labour Day
        $this->assertSame('2027-03-08', SaleDates::addBusinessDays(Carbon::parse('2027-03-05'), 1, 'NSW')->toDateString());
    }

    public function test_unconditional_marks_the_listing_sold_and_settlement_winds_links_down(): void
    {
        $this->accept();
        $sale = Sale::query()->sole();
        $party = app(Conveyancers::class)->invite($this->listing, 'seller', ['name' => 'Carla', 'email' => 'carla@c.test'], $this->seller);
        $form = app(Vault::class)->store($this->listing, "%PDF-1.7\nx", 'c.pdf', 'contract', null, $this->seller)->document;
        $link = app(Disclosure::class)->share($this->listing, $sale->buyer()->firstOrFail(), [$form]);

        $this->actingAs($this->seller)->put("{$this->base}/sale/milestones/unconditional", ['done' => true])->assertSessionHasNoErrors();
        $sale->refresh();
        $this->assertSame('unconditional', $sale->status);
        $listing = $this->listing->refresh();
        $this->assertSame(ListingStatus::Sold, $listing->status);
        $this->assertSame(1250000, $listing->sold_price);
        $this->assertFalse($listing->sold_price_disclosed);

        $this->actingAs($this->seller)->put("{$this->base}/sale/show-price", ['show' => true])->assertSessionHasNoErrors();
        $this->assertTrue($this->listing->refresh()->sold_price_disclosed);

        $this->actingAs($this->seller)->put("{$this->base}/sale/milestones/settled", ['done' => true])->assertSessionHasNoErrors();
        $this->assertSame('settled', $sale->refresh()->status);
        $this->assertSame(now()->addDays(60)->toDateString(), $party->refresh()->expires_at?->toDateString());
        $this->assertSame(now()->addDays(30)->toDateString(), $link->refresh()->expires_at?->toDateString());
        $this->actingAs($this->seller)->put("{$this->base}/sale/milestones/deposit_paid", ['done' => true])->assertNotFound(); // no sale in progress
    }

    public function test_reminders_and_dashboard_actions_for_deadlines(): void
    {
        $this->accept();
        $sale = Sale::query()->sole();
        $party = app(Conveyancers::class)->invite($this->listing, 'seller', ['name' => 'Carla', 'email' => 'carla@c.test'], $this->seller);
        app(Sales::class)->update($sale, 'exchanged', ['done' => true], 'Carla', 'conveyancer');
        Notification::fake();

        $this->travelTo(Carbon::parse('2026-12-23 09:00', 'Australia/Sydney'));
        $this->artisan('soldly:sales:remind')->expectsOutput('1 steps reminded.')->assertSuccessful(); // cooling-off ends 24 Dec
        Notification::assertSentTo($this->seller, SaleStepDue::class);
        Notification::assertSentTo(new AnonymousNotifiable, SaleStepDue::class, fn (SaleStepDue $n, $c, AnonymousNotifiable $to) => $to->routes['mail'] === $party->email);
        $this->artisan('soldly:sales:remind')->expectsOutput('0 steps reminded.')->assertSuccessful();

        $this->actingAs($this->seller)->get('/seller')->assertInertia(fn (AssertableInertia $p) => $p->where('actions', fn ($actions) => collect($actions)->contains(fn ($a) => $a['key'] === "sale-{$sale->id}-cooling_off_ends" && $a['tone'] === 'orange')));

        // Finance passes without approval; two weeks out, the clearance certificate is flagged.
        $this->travelTo(Carbon::parse('2027-01-15 09:00', 'Australia/Sydney'));
        $this->actingAs($this->seller)->get('/seller')->assertInertia(fn (AssertableInertia $p) => $p->where('actions', function ($actions) use ($sale) {
            $byKey = collect($actions)->keyBy('key');

            return str_contains((string) $byKey["sale-{$sale->id}-finance_approved"]['title'], 'the date passed without it')
                && $byKey["sale-{$sale->id}-clearance_certificate"]['tone'] === 'red';
        }));
    }

    public function test_net_proceeds_for_the_asking_price_and_each_offer(): void
    {
        $proceeds = app(NetProceeds::class);
        $inputs = $proceeds->inputs($this->listing);
        $this->assertSame(18273, $inputs['discharge_cents']); // NSW
        $this->assertSame(155000, $inputs['conveyancing_cents']);

        $this->actingAs($this->seller)->put("{$this->base}/proceeds", ['conveyancing_cents' => 180000, 'mortgage_cents' => 50000000, 'lender_fee_cents' => 35000, 'adjustments_cents' => -42000, 'commission_percent' => 2])->assertSessionHasNoErrors();
        $this->actingAs($this->seller)->get($this->base)->assertInertia(fn (AssertableInertia $p) => $p
            ->where('proceeds.price_cents', 125000000)
            ->where('proceeds.result.net_cents', 125000000 - 180000 - 50000000 - 18273 - 35000 - 42000) // commission ignored for private sales
            ->where('proceeds.result.withholding_cents', 18750000)
            ->where('proceeds.agency', false));

        $clearance = app(ComplianceChecklist::class)->sync($this->listing)['clearance_certificate'];
        app(ComplianceChecklist::class)->attach($clearance, app(Vault::class)->store($this->listing, "%PDF-1.7\ncc", 'cc.pdf', 'clearance_certificate', null, $this->seller), $this->seller);
        $this->assertNull($proceeds->calculate($this->listing, 100000000)['withholding_cents']);

        $offer = app(Offers::class)->submit($this->listing, ['price' => 1100000], ['name' => 'Ola', 'email' => 'ola@b.test', 'phone' => '0400 111 222'], 'web', null, true);
        $this->actingAs($this->seller)->get("/seller/offers/{$this->listing->public_id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('offers.0.id', $offer->id)
            ->where('offers.0.net_cents', 110000000 - 180000 - 50000000 - 18273 - 35000 - 42000));

        // The admin sets the starting figures.
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->put('/admin/pricing/proceeds', ['discharge_fee_cents' => ['QLD' => 22000, 'NSW' => 18273], 'conveyancing_cents' => 160000])->assertSessionHasNoErrors();
        $this->assertSame(22000, ((array) app(Settings::class)->get('proceeds.discharge_fee_cents'))['QLD']);
        $qld = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'state' => 'QLD']);
        $this->assertSame(22000, $proceeds->inputs($qld)['discharge_cents']);
        $this->assertNull($proceeds->inputs(Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'state' => 'TAS']))['discharge_cents']);
    }

    public function test_buyers_and_the_record_see_the_sale(): void
    {
        $offer = $this->accept();
        $sale = Sale::query()->sole();
        app(Sales::class)->update($sale, 'contract_signed', ['done' => true], 'Carla', 'conveyancer');

        $this->get('/offers/'.$offer->token)->assertInertia(fn (AssertableInertia $p) => $p
            ->where('sale.status', 'Contract signed, not exchanged yet') // NSW: binding at exchange (Sprint 26.3)
            ->where('sale.steps.0.key', 'contract_signed')
            ->where('sale.steps.0.done_by', 'Carla'));

        $response = $this->actingAs($this->seller)->get("{$this->base}/sale/record.zip")->assertOk();
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = (string) $zip->getNameIndex($i);
        }
        $this->assertContains('sale-record.pdf', $names);
        $this->assertContains('offers-register.pdf', $names);
        $zip->close();
    }

    public function test_in_south_australia_cooling_off_starts_when_the_form_1_is_served(): void
    {
        $this->listing->update(['state' => 'SA']);
        $this->accept();
        $sale = Sale::query()->sole();
        app(Sales::class)->update($sale, 'contract_signed', ['done' => true], 'Carla', 'conveyancer'); // Wed 16 Dec
        $this->assertSame('2026-12-18 17:30', $this->local($this->step($sale, 'cooling_off_ends')->due_at)); // 2 business days, 5pm in Adelaide

        $this->travelTo(Carbon::parse('2026-12-21 10:00', 'Australia/Sydney')); // Form 1 served the next Monday
        $form1 = app(Vault::class)->store($this->listing, "%PDF-1.7\nform 1", 'form1.pdf', 'form_1', null, $this->seller)->document;
        app(Disclosure::class)->share($this->listing, $sale->buyer()->firstOrFail(), [$form1]);
        $this->assertSame('2026-12-23 17:30', $this->local($this->step($sale->refresh(), 'cooling_off_ends')->due_at));
    }

    public function test_ai_reads_an_issue_date_for_the_seller_to_check(): void
    {
        $this->app->instance(AiClient::class, (new FakeAiClient)->push('{"issued_on": "2026-11-30"}'));
        $version = app(Vault::class)->store($this->listing, "%PDF-1.7\nreport", 'report.pdf', 'building_report', null, $this->seller);
        $version->refresh();
        $this->assertSame('2026-11-30', $version->issued_on?->toDateString());
        $this->assertSame('ai', $version->issued_on_source);
        $this->actingAs($this->seller)->get($this->base)->assertInertia(fn (AssertableInertia $p) => $p->where('documents.0.versions.0.issued_by_ai', true));

        $this->actingAs($this->seller)->put("{$this->base}/versions/{$version->id}/issued", ['issued_on' => '2026-12-01'])->assertSessionHasNoErrors();
        $this->assertSame('seller', $version->refresh()->issued_on_source);
        $this->actingAs($this->seller)->put("{$this->base}/versions/{$version->id}/issued", ['issued_on' => now()->addDay()->toDateString()])->assertSessionHasErrors('issued_on');
    }

    public function test_retention_deletes_files_of_listings_that_never_sold(): void
    {
        $old = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Withdrawn]);
        $version = app(Vault::class)->store($old, "%PDF-1.7\nold", 'old.pdf', 'contract', null, $this->seller);
        $kept = app(Vault::class)->store($this->listing, "%PDF-1.7\nnew", 'new.pdf', 'contract', null, $this->seller);
        Listing::acrossAgencies()->whereKey($old->id)->update(['updated_at' => now()->subYears(3)]);

        $this->artisan('soldly:vault:retention')->expectsOutput('1 files deleted.')->assertSuccessful();
        $version = DocumentVersion::query()->findOrFail($version->id);
        $this->assertNotNull($version->file_deleted_at);
        Storage::disk('local')->assertMissing($version->path);
        Storage::disk('local')->assertExists($kept->path);
        $this->assertSame(64, strlen($version->sha256)); // the fingerprint stays
        $this->assertSame(0, SaleParty::query()->count() + DisclosureLink::query()->count());
        $this->actingAs($this->seller)->get("/seller/listings/{$old->public_id}/legal/versions/{$version->id}")->assertStatus(410);
    }
}
