<?php

namespace Tests\Feature\Sre;

use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Models\Refund;
use App\Domain\Billing\Payments;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Seller\Credits\PackageCredits;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Sre\Notifications\SreStatementClosed;
use App\Domain\Sre\SreOrder;
use App\Domain\Sre\Statements\SreStatements;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

/** Sprint 32.1: the monthly statement of what Soldly owes socialrealestate.ai. */
class SreStatementTest extends BillingTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sre.statements_email' => 'accounts@sre.test']);
        $this->seed(SellerPackageSeeder::class);
        Notification::fake();
        Storefront::query()->firstOrCreate(['is_house' => true], ['name' => 'SoldSolo Homes', 'slug' => 'house']);
        Suburb::query()->create(['name' => 'Manly', 'postcode' => '2095', 'state' => 'NSW', 'slug' => 'manly-nsw-2095']);
        SellerPackage::query()->whereNull('storefront_id')->where('slug', 'plus')->update(['includes_sre' => true]);
        app(Settings::class)->set('sre.package_cost_cents', 19900);
        $this->admin = User::factory()->superAdmin()->withTwoFactor()->create();
    }

    private function paidOrder(string $when): Order
    {
        $this->travelTo(Carbon::parse($when, 'Australia/Sydney'));
        $order = app(PackageCredits::class)->buy(User::factory()->create(), 'plus', ['street_address' => '10 Bay Street', 'place' => 'Manly NSW 2095']);
        app(Payments::class)->markPaid($order, 'pi_'.$order->id, 'card');

        return $order->refresh();
    }

    public function test_the_month_adds_up_sre_parts_less_refunds(): void
    {
        $a = $this->paidOrder('2027-03-02 09:00');
        $b = $this->paidOrder('2027-03-31 23:30'); // still March in Sydney
        $this->paidOrder('2027-04-01 00:30');
        $this->travelTo(Carbon::parse('2027-03-20 10:00', 'Australia/Sydney'));
        Refund::query()->create(['order_id' => $a->id, 'amount_cents' => $a->total_cents, 'reason' => 'Changed mind', 'status' => 'succeeded']);
        $agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        SreOrder::query()->create(['listing_id' => Listing::factory()->create(['agency_id' => $agency->id])->id, 'agency_id' => $agency->id, 'package_id' => 'flex', 'name' => 'FlexSale', 'price_cents' => 19900]);
        app(Settings::class)->set('sre.referral_percent', 10);

        $statements = app(SreStatements::class);
        $lines = $statements->lines('2027-03');
        $this->assertSame([19900, 19900, -19900], array_column($lines, 'cents'));
        $this->assertSame([$a->public_id, $b->public_id, $a->public_id], array_column($lines, 'reference'));
        $totals = $statements->totals('2027-03');
        $this->assertSame([19900, 1990, 17910], [$totals['owed_cents'], $totals['referral_cents'], $totals['net_cents']]);
        $this->assertSame('Harbour Realty', $statements->agencyOrders('2027-03')[0]['agency']);
    }

    public function test_reconciling_and_closing_the_month(): void
    {
        $a = $this->paidOrder('2027-03-02 09:00');
        $b = $this->paidOrder('2027-03-05 09:00');
        $this->travelTo(Carbon::parse('2027-04-03 10:00', 'Australia/Sydney'));

        $csv = "reference,amount\n{$a->public_id},199.00\n{$b->public_id},\$150.00\nsomething-else,10\n";
        $this->actingAs($this->admin)->post('/admin/sre-statement/2027-03/figures', ['file' => UploadedFile::fake()->createWithContent('sre.csv', $csv)])->assertSessionHasNoErrors();
        $rows = collect(app(SreStatements::class)->reconcile('2027-03'))->keyBy('reference');
        $this->assertSame('matched', $rows[$a->public_id]['result']);
        $this->assertSame('differs', $rows[$b->public_id]['result']);
        $this->assertSame('only_sre', $rows['something-else']['result']);

        $this->actingAs($this->admin)->post('/admin/sre-statement/2027-03/close')->assertSessionHasErrors(['period']);
        $this->actingAs($this->admin)->put('/admin/sre-statement/2027-03/notes', ['reference' => $b->public_id, 'note' => 'SRE used last month\'s price']);
        $this->actingAs($this->admin)->put('/admin/sre-statement/2027-03/notes', ['reference' => 'something-else', 'note' => 'Not a Soldly order']);
        $this->actingAs($this->admin)->post('/admin/sre-statement/2027-03/close')->assertSessionHasNoErrors();

        Notification::assertSentTo(new AnonymousNotifiable, SreStatementClosed::class, fn ($n, $c, AnonymousNotifiable $to) => $to->routes['mail'] === 'accounts@sre.test');
        $this->actingAs($this->admin)->get('/admin/sre-statement?period=2027-03')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/sre-statement')->where('statement.status', 'closed')->where('statement.totals.owed_cents', 39800)->has('statement.lines', 2));

        // Locked: later orders and figures don't change it.
        $this->actingAs($this->admin)->post('/admin/sre-statement/2027-03/figures', ['file' => UploadedFile::fake()->createWithContent('sre.csv', $csv)])->assertSessionHasErrors(['period']);
        $this->actingAs($this->admin)->get('/admin/sre-statement/2027-03.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString($a->public_id, (string) $this->actingAs($this->admin)->get('/admin/sre-statement/2027-03.csv')->getContent());
    }

    public function test_sre_figures_come_from_its_api_and_a_month_closes_only_once_ended(): void
    {
        $a = $this->paidOrder('2027-03-02 09:00');
        config(['sre.base_url' => 'https://sre.test', 'sre.client_secret' => 'sre-secret']);
        Http::fake([
            'sre.test/oauth/token' => Http::response(['access_token' => 't', 'expires_in' => 3600]),
            'sre.test/api/partner/v1/statements/2027-03' => Http::response(['lines' => [['reference' => $a->public_id, 'amount_cents' => 19900]]]),
        ]);
        $this->actingAs($this->admin)->post('/admin/sre-statement/2027-03/fetch')->assertSessionHas('status', '1 lines from socialrealestate.ai loaded.');
        $this->assertSame(0, app(SreStatements::class)->totals('2027-03')['unexplained']);

        $this->actingAs($this->admin)->post('/admin/sre-statement/2027-03/close')->assertSessionHasErrors(['period' => 'A month can be closed once it has ended.']);
    }

    public function test_only_super_admins(): void
    {
        $this->actingAs(User::factory()->support()->withTwoFactor()->create())->get('/admin/sre-statement')->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/sre-statement?period=2027-13')->assertNotFound();
    }
}
