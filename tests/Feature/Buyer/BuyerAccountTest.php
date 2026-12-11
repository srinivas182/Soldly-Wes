<?php

namespace Tests\Feature\Buyer;

use App\Domain\Buyer\BuyerHistory;
use App\Domain\Buyer\Models\BuyerLink;
use App\Domain\Buyer\Models\BuyerProfile;
use App\Domain\Buyer\Models\BuyerSearch;
use App\Domain\Contact\Models\Contact;
use App\Domain\Identity\SignIn\EmailSignInLink;
use App\Domain\Identity\SignIn\LoginToken;
use App\Domain\Inspection\MobileVerification;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Offer\Models\Offer;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class BuyerAccountTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00', 'Australia/Sydney'));
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test']);
        Notification::fake();
        $this->seed([SellerPackageSeeder::class, AgencyPlanSeeder::class]);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->seller = User::factory()->create(['name' => 'Kate Seller']);
        $this->listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'listed_at' => now()->subDays(3),
            'sale_method' => SaleMethod::PrivateTreaty, 'street_number' => '12', 'street_name' => 'Harbour St', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095',
            'seller_package_id' => SellerPackage::query()->where('slug', 'plus')->value('id')]);
        $this->mock(MobileVerification::class, function ($mock): void {
            $mock->shouldReceive('check')->andReturnUsing(fn (string $phone, string $code) => $code === '123456');
            $mock->shouldReceive('send')->andReturn('sms');
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** An account made by a Sprint 1 alert sign-up: a random password nobody knows. */
    private function alertBuyer(string $email = 'bea@buyer.test'): User
    {
        return User::factory()->create(['name' => 'Bea Buyer', 'email' => $email, 'password' => Hash::make(Str::password(32))]);
    }

    private function emailedCode(User $user): string
    {
        $code = null;
        Notification::assertSentTo($user, EmailSignInLink::class, function (EmailSignInLink $n) use (&$code) {
            $code = $n->code;

            return true;
        });

        return (string) $code;
    }

    public function test_an_alert_sign_up_signs_in_with_the_emailed_code(): void
    {
        $user = $this->alertBuyer();

        $this->post('/login/link', ['email' => 'Bea@Buyer.test'])->assertSessionHas('status');
        $code = $this->emailedCode($user);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertSame(1, LoginToken::query()->whereNotNull('code_hash')->count());

        $this->post('/login/code', ['email' => 'bea@buyer.test', 'code' => $code])->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->fresh()?->hasVerifiedEmail());

        // The code works once.
        auth()->logout();
        $this->post('/login/code', ['email' => 'bea@buyer.test', 'code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_five_wrong_codes_end_the_code(): void
    {
        $user = $this->alertBuyer();
        $this->post('/login/link', ['email' => 'bea@buyer.test']);
        $code = $this->emailedCode($user);
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login/code', ['email' => 'bea@buyer.test', 'code' => $wrong])->assertSessionHasErrors('code');
        }
        $this->post('/login/code', ['email' => 'bea@buyer.test', 'code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_a_code_for_one_email_does_not_work_for_another_and_expires(): void
    {
        $bea = $this->alertBuyer();
        $this->alertBuyer('other@buyer.test');
        $this->post('/login/link', ['email' => 'bea@buyer.test']);
        $code = $this->emailedCode($bea);

        $this->post('/login/code', ['email' => 'other@buyer.test', 'code' => $code])->assertSessionHasErrors('code');
        Carbon::setTestNow(now()->addMinutes(16));
        $this->post('/login/code', ['email' => 'bea@buyer.test', 'code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_the_sign_in_link_takes_the_buyer_back_where_they_started(): void
    {
        $user = $this->alertBuyer();
        $this->post('/login/link', ['email' => 'bea@buyer.test', 'redirect' => '/buyer/offers']);
        $this->post('/login/code', ['email' => 'bea@buyer.test', 'code' => $this->emailedCode($user)])->assertRedirect('/buyer/offers');

        $this->post('/logout');
        $this->post('/login/link', ['email' => 'bea@buyer.test', 'redirect' => '//evil.test']);
        $this->assertNull(LoginToken::query()->latest('id')->value('redirect_to'));
    }

    private function makeOfferAs(string $email, string $phone = '0412 345 678'): Offer
    {
        $page = 'http://homes.soldly.test'.app(PublicListings::class)->path($this->listing);
        $this->post($page.'/offers', [
            'name' => 'Bea Buyer', 'email' => $email, 'phone' => $phone, 'code' => '123456', 'understood' => true,
            'price' => 1250000, 'deposit_percent' => 10, 'settlement_days' => 42, 'conditions' => [], 'buyer_names' => ['Bea Buyer'],
        ])->assertRedirect();

        return Offer::query()->latest('id')->firstOrFail();
    }

    public function test_past_offers_attach_to_a_verified_account_and_private_links_keep_working(): void
    {
        $offer = $this->makeOfferAs('BEA@buyer.test');
        $user = $this->alertBuyer();

        $this->actingAs($user)->get('/buyer/offers')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/buyer/offers')
            ->has('offers', 1)
            ->where('offers.0.address', $this->listing->displayAddress())
            ->where('offers.0.url', '/offers/'.$offer->token));
        $this->assertSame(1, BuyerLink::query()->where('user_id', $user->id)->where('linkable_type', 'contact')->count());

        auth()->logout();
        $this->get('/offers/'.$offer->token)->assertOk();
    }

    public function test_nothing_is_claimed_without_a_verified_email(): void
    {
        $this->makeOfferAs('bea@buyer.test');
        $user = $this->alertBuyer();
        $user->forceFill(['email_verified_at' => null])->save();

        $this->assertSame(0, app(BuyerHistory::class)->claim($user));
        $this->assertSame(0, BuyerLink::query()->count());
    }

    public function test_a_confirmed_mobile_claims_documents_and_signing_requests(): void
    {
        $user = $this->alertBuyer('new-address@buyer.test');
        $documentId = DB::table('documents')->insertGetId(['listing_id' => $this->listing->id, 'kind' => 'contract', 'title' => 'Contract for sale', 'created_at' => now(), 'updated_at' => now()]);
        $versionId = DB::table('document_versions')->insertGetId(['document_id' => $documentId, 'version' => 1, 'disk' => 'local', 'path' => 'x.pdf', 'original_name' => 'x.pdf',
            'mime' => 'application/pdf', 'size_bytes' => 10, 'sha256' => str_repeat('a', 64), 'uploaded_role' => 'seller', 'created_at' => now()]);
        DB::table('disclosure_links')->insert(['listing_id' => $this->listing->id, 'token_hash' => hash('sha256', 'd1'), 'token_encrypted' => Crypt::encryptString(str_repeat('d', 40)),
            'name' => 'Bea', 'email' => 'old@buyer.test', 'mobile' => '+61412345678', 'sent_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $envelopeId = DB::table('envelopes')->insertGetId(['listing_id' => $this->listing->id, 'document_id' => $documentId, 'document_version_id' => $versionId, 'kind' => 'contract',
            'title' => 'Contract for sale', 'status' => 'sent', 'sent_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('envelope_signers')->insert(['envelope_id' => $envelopeId, 'position' => 1, 'role' => 'buyer', 'name' => 'Bea', 'email' => 'old@buyer.test', 'mobile' => '+61412345678',
            'token_hash' => hash('sha256', 's1'), 'token_encrypted' => Crypt::encryptString(str_repeat('s', 40)), 'created_at' => now(), 'updated_at' => now()]);
        // A seller signer with the same mobile is not a buyer's request.
        DB::table('envelope_signers')->insert(['envelope_id' => $envelopeId, 'position' => 2, 'role' => 'seller', 'name' => 'Bea', 'email' => 'old@buyer.test', 'mobile' => '+61412345678',
            'token_hash' => hash('sha256', 's2'), 'token_encrypted' => Crypt::encryptString(str_repeat('t', 40)), 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($user)->get('/buyer/offers')->assertInertia(fn (AssertableInertia $page) => $page->has('documents', 0)->has('signing', 0));

        $this->post('/buyer/ready/mobile-code', ['phone' => '0412 345 678'])->assertSessionHas('status');
        $this->post('/buyer/ready/mobile', ['phone' => '0412 345 678', 'code' => '999999'])->assertSessionHasErrors('code');
        $this->post('/buyer/ready/mobile', ['phone' => '0412 345 678', 'code' => '123456'])->assertSessionHas('status');
        $this->assertSame('+61412345678', BuyerProfile::query()->where('user_id', $user->id)->value('mobile'));

        $this->get('/buyer/offers')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('documents', 1)
            ->where('documents.0.url', url('/disclosure/'.str_repeat('d', 40)))
            ->has('signing', 1)
            ->where('signing.0.state', 'Waiting for you to sign')
            ->where('signing.0.url', url('/sign/'.str_repeat('s', 40))));
    }

    public function test_the_inspections_page_lists_claimed_bookings_and_enquiries(): void
    {
        $user = $this->alertBuyer();
        $contact = Contact::query()->create(['name' => 'Bea', 'email' => 'bea@buyer.test', 'kind' => 'buyer', 'source' => 'web']);
        $inspectionId = DB::table('inspections')->insertGetId(['listing_id' => $this->listing->id, 'type' => 'open_home', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addMinutes(30),
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('inspection_bookings')->insert(['inspection_id' => $inspectionId, 'contact_id' => $contact->id, 'token' => str_repeat('b', 40), 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($user)->get('/buyer/inspections')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/buyer/inspections')
            ->has('bookings', 1)
            ->where('bookings.0.upcoming', true)
            ->where('bookings.0.calendar', '/inspection-bookings/'.str_repeat('b', 40).'.ics'));
    }

    public function test_the_ready_to_buy_profile_fills_the_offer_form_and_skips_the_code(): void
    {
        $user = $this->alertBuyer();
        BuyerProfile::query()->create(['user_id' => $user->id, 'mobile' => '+61412345678', 'mobile_verified_at' => now()]);
        $this->actingAs($user)->put('/buyer/ready', ['conveyancer_name' => 'Harbour Conveyancing', 'conveyancer_email' => 'Help@Harbour.test', 'open_to_contact' => true])
            ->assertSessionHas('status');

        $page = 'http://homes.soldly.test'.app(PublicListings::class)->path($this->listing);
        $this->get($page.'/offer')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('prefill.name', 'Bea Buyer')
            ->where('prefill.email', 'bea@buyer.test')
            ->where('prefill.phone', '0412345678')
            ->where('prefill.conveyancer', 'Harbour Conveyancing (help@harbour.test)')
            ->where('prefill.mobile_confirmed', true));

        $this->post($page.'/offers', [
            'name' => 'Bea Buyer', 'email' => 'bea@buyer.test', 'phone' => '0412 345 678', 'understood' => true,
            'price' => 1250000, 'deposit_percent' => 10, 'settlement_days' => 42, 'conditions' => [], 'buyer_names' => ['Bea Buyer'],
        ])->assertRedirect();
        $this->assertSame(1, Offer::query()->count());

        // A different mobile still needs a code.
        $this->post($page.'/offers', [
            'name' => 'Bea Buyer', 'email' => 'bea@buyer.test', 'phone' => '0499 999 999', 'understood' => true,
            'price' => 1260000, 'deposit_percent' => 10, 'settlement_days' => 42, 'conditions' => [], 'buyer_names' => ['Bea Buyer'],
        ])->assertSessionHasErrors('code');
    }

    public function test_the_ready_page_shows_the_checklist(): void
    {
        $user = $this->alertBuyer();

        $this->actingAs($user)->get('/buyer/ready')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/buyer/ready')
            ->where('profile.mobile_verified', false)
            ->where('profile.open_to_contact', false)
            ->where('badges.id', null)
            ->where('can_delete', true));
    }

    public function test_stop_all_emails_stops_every_search(): void
    {
        $user = $this->alertBuyer();
        $search = BuyerSearch::query()->create(['user_id' => $user->id, 'property_types' => [], 'token' => Str::random(48), 'confirmed_at' => now()]);
        BuyerProfile::query()->create(['user_id' => $user->id, 'open_to_contact' => true]);

        $this->actingAs($user)->post('/buyer/ready/stop-emails')->assertSessionHas('status');
        $this->assertNotNull($search->fresh()?->stopped_at);
        $profile = BuyerProfile::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertNotNull($profile->emails_stopped_at);
        $this->assertFalse($profile->open_to_contact);

        $this->post('/buyer/ready/resume-emails');
        $this->assertNull($profile->fresh()?->emails_stopped_at);
    }

    public function test_a_buyer_downloads_their_data(): void
    {
        $this->makeOfferAs('bea@buyer.test');
        $user = $this->alertBuyer();
        BuyerSearch::query()->create(['user_id' => $user->id, 'property_types' => ['house'], 'max_price' => 1500000, 'token' => Str::random(48), 'confirmed_at' => now()]);

        $response = $this->actingAs($user)->get('/buyer/ready/my-data.json');
        $response->assertOk()->assertHeader('Content-Type', 'application/json');
        $data = json_decode((string) $response->streamedContent(), true);
        $this->assertSame('bea@buyer.test', $data['account']['email']);
        $this->assertCount(1, $data['searches']);
        $this->assertCount(1, $data['offers']);
        $this->assertSame(1250000, $data['offers'][0]['price']);
    }

    public function test_a_buyer_only_account_is_deleted_after_typing_the_email(): void
    {
        $offer = $this->makeOfferAs('bea@buyer.test');
        $user = $this->alertBuyer();
        BuyerSearch::query()->create(['user_id' => $user->id, 'property_types' => [], 'token' => Str::random(48), 'confirmed_at' => now()]);

        $this->actingAs($user)->delete('/buyer/account', ['confirm_email' => 'wrong@buyer.test'])->assertSessionHasErrors('confirm_email');
        $this->delete('/buyer/account', ['confirm_email' => ' BEA@buyer.test '])->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull(User::query()->find($user->id));
        $this->assertSame(0, BuyerSearch::query()->count());
        $this->assertNotNull($offer->fresh());
    }

    public function test_a_seller_cannot_delete_their_account_from_the_buyer_page(): void
    {
        $this->actingAs($this->seller)->get('/buyer/ready')->assertInertia(fn (AssertableInertia $page) => $page->where('can_delete', false));
        $this->delete('/buyer/account', ['confirm_email' => $this->seller->email])->assertForbidden();
    }

    public function test_the_seller_menu_opens_the_legal_page(): void
    {
        $this->actingAs($this->seller)->get('/seller/documents')->assertRedirect('/seller/listings/'.$this->listing->public_id.'/legal');
    }
}
