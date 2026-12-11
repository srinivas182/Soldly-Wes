<?php

namespace Tests\Feature\Privacy;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Models\Order;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\PartnerEnquiry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Sprint 20.2 (manual observation O-03): a privacy request finds, exports and deletes the person's
 * own account, listings, saved searches and website enquiries, not only contact records. Payments
 * are kept for five years because tax law requires it.
 */
class PrivacyCoversEverythingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->admin = User::factory()->superAdmin()->withTwoFactor()->create();
    }

    private function seller(ListingStatus $status = ListingStatus::Sold): User
    {
        $seller = User::factory()->create(['email' => 'olivia@example.test', 'phone' => '0412 345 678', 'name' => 'Olivia Chen']);
        Listing::factory()->create(['agency_id' => null, 'seller_id' => $seller->id, 'status' => $status->value]);
        Order::query()->create(['kind' => OrderKind::SellerPackage, 'user_id' => $seller->id, 'buyer_name' => 'Olivia Chen', 'buyer_email' => 'olivia@example.test',
            'subtotal_cents' => 129500, 'total_cents' => 129500, 'gst_cents' => 11773]);
        DB::table('buyer_searches')->insert(['user_id' => $seller->id, 'name' => 'Beach homes', 'property_types' => '[]', 'frequency' => 'daily', 'token' => str()->random(32), 'created_at' => now(), 'updated_at' => now()]);

        return $seller;
    }

    public function test_a_seller_with_an_account_is_found_and_exported(): void
    {
        $this->seller();

        $this->actingAs($this->admin)->get('/admin/privacy?q=Olivia@Example.test')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('results.account.name', 'Olivia Chen')->where('results.account.listings', 1)
                ->where('results.account.saved_searches', 1)->where('results.payments', 1)->where('results.blocker', null));
        // Found by mobile too.
        $this->get('/admin/privacy?q=%2B61412345678')->assertInertia(fn (AssertableInertia $p) => $p->where('results.account.email', 'olivia@example.test'));

        $export = $this->postJson('/admin/privacy/export', ['q' => 'olivia@example.test'])->assertOk();
        $this->assertStringContainsString('soldsolo-privacy-export-', (string) $export->headers->get('Content-Disposition'));
        $export->assertJsonPath('account.name', 'Olivia Chen')->assertJsonCount(1, 'listings')->assertJsonCount(1, 'payments')->assertJsonCount(1, 'saved_searches');
    }

    public function test_a_website_enquirer_is_found_and_deleted(): void
    {
        PartnerEnquiry::query()->create(['type' => 'general', 'status' => 'new', 'name' => 'Mark Evans', 'email' => 'mark.evans@example.test', 'message' => 'Can I list a tenanted unit?']);

        $this->actingAs($this->admin)->get('/admin/privacy?q=mark.evans@example.test')
            ->assertInertia(fn (AssertableInertia $p) => $p->where('results.website_enquiries', 1)->where('results.account', null));
        $this->postJson('/admin/privacy/export', ['q' => 'mark.evans@example.test'])->assertJsonPath('website_enquiries.0.message', 'Can I list a tenanted unit?');

        $this->delete('/admin/privacy', ['q' => 'mark.evans@example.test', 'confirm' => 'DELETE'])
            ->assertSessionHas('status', 'Deleted 0 contact records, 1 website enquiries and cleared 0 older enquiries.');
        $this->assertSame(0, PartnerEnquiry::query()->count());
    }

    public function test_deleting_removes_the_account_but_keeps_payments_for_tax(): void
    {
        $seller = $this->seller();

        $this->actingAs($this->admin)->delete('/admin/privacy', ['q' => 'olivia@example.test', 'confirm' => 'DELETE'])
            ->assertSessionHas('status', 'Deleted their account, 0 contact records and cleared 0 older enquiries. 1 payment records are kept for five years because tax law requires it.');

        $this->assertModelMissing($seller);
        $this->assertSame(0, DB::table('buyer_searches')->count());
        $this->assertSame(1, Order::query()->count());
        $this->assertNull(Listing::acrossAgencies()->sole()->seller_id);
    }

    public function test_an_account_with_a_live_listing_or_on_a_team_cannot_be_deleted_yet(): void
    {
        $seller = $this->seller(ListingStatus::Active);
        $this->actingAs($this->admin)->get('/admin/privacy?q=olivia@example.test')
            ->assertInertia(fn (AssertableInertia $p) => $p->where('results.blocker', 'This person has 1 listing(s) waiting for approval, live or under offer. Withdraw them first.'));
        $this->delete('/admin/privacy', ['q' => 'olivia@example.test', 'confirm' => 'DELETE'])->assertSessionHasErrors('q');
        $this->assertModelExists($seller);

        $agent = User::factory()->memberOf(Agency::factory()->create(), AgencyRole::Agent)->create(['email' => 'agent@agency.test']);
        $this->delete('/admin/privacy', ['q' => 'agent@agency.test', 'confirm' => 'DELETE'])->assertSessionHasErrors('q');
        $this->delete('/admin/privacy', ['q' => $this->admin->email, 'confirm' => 'DELETE'])->assertSessionHasErrors('q');
        $this->assertModelExists($agent);
        $this->assertModelExists($this->admin);
    }
}
