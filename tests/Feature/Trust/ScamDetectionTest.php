<?php

namespace Tests\Feature\Trust;

use App\Domain\Contact\Models\Contact;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\Message;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Listing\Review\ListingApprovals;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Offer\Offers;
use App\Domain\Trust\BankDetails;
use App\Domain\Trust\DuplicateListings;
use App\Domain\Trust\Models\TrustReport;
use App\Domain\Trust\Models\TrustSignal;
use App\Domain\Trust\TrustSignals;
use App\Domain\Verification\BuyerIdentity;
use App\Domain\Verification\Models\BuyerVerification;
use App\Models\User;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 17.5: fake-buyer warnings, deposit-redirection protection and duplicate listings. */
class ScamDetectionTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        Notification::fake();
        Http::fake();
        $this->seller = User::factory()->create(['name' => 'Sam Seller']);
    }

    /** @param  array<string, mixed>  $attributes */
    private function listing(array $attributes = []): Listing
    {
        return Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'street_number' => '12', 'street_name' => 'Harbour Street',
            'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'latitude' => -33.797, 'longitude' => 151.288, ...$attributes]);
    }

    private function enquiry(Listing $listing, string $email, string $message, ?string $phone = null): Conversation
    {
        app(ListingEnquiries::class)->receive($listing, ['name' => 'Bob Buyer', 'email' => $email, 'phone' => $phone, 'message' => $message]);

        return Conversation::query()->where('listing_id', $listing->id)->latest('id')->firstOrFail();
    }

    public function test_bank_details_are_spotted_without_catching_phone_numbers_or_prices(): void
    {
        foreach (['Please pay the deposit to BSB 062-000 account 12345678', 'Acc no: 1234 5678', 'You can use my PayID bob@example.com', 'IBAN GB33BUKB20201555555555',
            'Transfer the deposit to 062 000 1234567 today'] as $yes) {
            $this->assertTrue(BankDetails::found($yes), $yes);
        }
        foreach (['Call me on 0412 345 678 to pay a visit', 'We offer $1,250,000 with a 10% deposit', 'Open home at 123 456 Street? No, 12 Harbour St', 'My number is 0412345678'] as $no) {
            $this->assertFalse(BankDetails::found($no), $no);
        }
    }

    public function test_bank_details_in_messages_get_a_banner_and_the_sender_confirms_first(): void
    {
        $listing = $this->listing();
        $conversation = $this->enquiry($listing, 'bob@example.test', 'Hi, my conveyancer says pay the deposit to BSB 062-000 account 12345678.');
        $this->assertTrue((bool) Message::query()->where('direction', 'in')->latest('id')->firstOrFail()->meta['bank_details']);

        $this->actingAs($this->seller)->get("/seller/inbox/{$conversation->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('current.messages.0.bank_details', true));

        $base = "/seller/inbox/{$conversation->id}/reply";
        $this->actingAs($this->seller)->post($base, ['body' => 'Our BSB is 123-456, account 99887766.', 'channel' => 'email'])->assertSessionHasErrors('confirm_bank_details');
        $this->assertSame(0, Message::query()->where('direction', 'out')->count());
        $this->actingAs($this->seller)->post($base, ['body' => 'Our BSB is 123-456, account 99887766.', 'channel' => 'email', 'confirm_bank_details' => true])->assertSessionHasNoErrors();
        $this->assertTrue((bool) Message::query()->where('direction', 'out')->sole()->meta['bank_details']);
        $this->actingAs($this->seller)->post($base, ['body' => 'Thanks, see you Saturday.', 'channel' => 'email'])->assertSessionHasNoErrors();
    }

    public function test_risky_buyers_get_a_plain_warning_that_a_verified_id_outweighs(): void
    {
        $listing = $this->listing();
        $conversation = $this->enquiry($listing, 'bob@mailinator.com', 'Is it still available?', '0550 123 456');
        $contact = Contact::query()->withoutGlobalScopes()->findOrFail($conversation->contact_id);
        $risk = app(TrustSignals::class)->riskFor($contact);
        $this->assertSame('medium', $risk['level']);
        $this->assertSame([TrustSignal::WORDS['disposable_email'], TrustSignal::WORDS['virtual_number']], $risk['reasons']);
        $this->assertSame('medium', $contact->refresh()->risk_level);

        $this->actingAs($this->seller)->get("/seller/inbox/{$conversation->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('current.contact.risk.level', 'medium')->has('current.contact.risk.reasons', 2));

        // A failed ID check adds weight; a later verified ID takes away the email and number worries.
        app(TrustSignals::class)->idFailed('bob@mailinator.com', null, $listing->id);
        $this->assertSame('high', app(TrustSignals::class)->riskFor($contact)['level']);
        BuyerVerification::query()->create([...BuyerIdentity::keysFor('bob@mailinator.com', null), 'method' => 'connectid', 'status' => 'verified', 'verified_at' => now(), 'expires_at' => now()->addYear()]);
        $this->assertSame(['level' => 'medium', 'reasons' => [TrustSignal::WORDS['id_failed']]], app(TrustSignals::class)->riskFor($contact));

        // Overseas numbers are noted too.
        $other = $this->enquiry($listing, 'ola@example.test', 'Hello there, I would like to buy this property please.', '+44 7700 900123');
        $this->assertSame([TrustSignal::WORDS['overseas_number']], app(TrustSignals::class)->riskFor(Contact::query()->withoutGlobalScopes()->findOrFail($other->contact_id))['reasons']);
    }

    public function test_copied_messages_and_offers_on_homes_far_apart_are_noticed(): void
    {
        $text = 'Hello, I am overseas for work and very interested. Can you send me the bank details for the holding deposit?';
        $homes = [$this->listing(), $this->listing(['street_number' => '20', 'latitude' => -37.81, 'longitude' => 144.96, 'state' => 'VIC']),
            $this->listing(['street_number' => '30', 'latitude' => -27.47, 'longitude' => 153.02, 'state' => 'QLD'])];
        foreach ($homes as $home) {
            $conversation = $this->enquiry($home, 'scam@example.test', $text);
        }
        $contact = Contact::query()->withoutGlobalScopes()->findOrFail($conversation->contact_id);
        $this->assertContains(TrustSignal::WORDS['copied_messages'], app(TrustSignals::class)->riskFor($contact)['reasons']);

        foreach ($homes as $home) {
            app(Offers::class)->submit($home, ['price' => 900000], ['name' => 'Scam Buyer', 'email' => 'scam@example.test', 'phone' => '0400 111 222'], 'web', null, true);
        }
        $this->assertSame(1, TrustSignal::query()->where('kind', 'offers_far_apart')->count());
        $this->assertSame('high', app(TrustSignals::class)->riskFor($contact)['level']);
    }

    public function test_the_same_home_listed_by_someone_else_goes_to_the_trust_team(): void
    {
        $this->seed(SellerPackageSeeder::class);
        $original = $this->listing(['unit_number' => null]);
        $copy = Listing::factory()->create(['agency_id' => null, 'seller_id' => User::factory()->create()->id, 'status' => ListingStatus::Draft, 'street_number' => '12',
            'street_name' => 'Harbour St', 'suburb_name' => 'MANLY', 'state' => 'NSW', 'postcode' => '2095', 'unit_number' => null,
            'seller_package_id' => SellerPackage::query()->whereNull('storefront_id')->value('id')]);
        $sameSeller = $this->listing(['street_number' => '14']); // a different home
        $this->assertNotSame(DuplicateListings::key($original), DuplicateListings::key($sameSeller));

        app(ListingApprovals::class)->submit($copy, $copy->seller);
        $report = TrustReport::query()->sole();
        $this->assertSame(['duplicate_listing', 'open'], [$report->kind, $report->status]);
        $this->assertEqualsCanonicalizing([$original->id, $copy->id], $report->evidence['listing_ids']);

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/trust')->assertInertia(fn (AssertableInertia $page) => $page->where('duplicates.0.id', $report->id)->has('duplicates.0.listings', 2));
        $this->actingAs($admin)->post("/admin/trust/duplicates/{$report->id}/dismiss")->assertSessionHas('status');
        $this->artisan('soldly:trust:duplicates')->expectsOutputToContain('New possible duplicates: 0.'); // not raised again
        $this->assertSame('dismissed', $report->refresh()->status);
    }
}
