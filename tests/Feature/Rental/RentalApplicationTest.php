<?php

namespace Tests\Feature\Rental;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Rental\Models\RentalApplicant;
use App\Domain\Rental\Models\RentalApplication;
use App\Domain\Rental\Models\RentalApplicationDocument;
use App\Domain\Rental\Notifications\RentalApplicationReceived;
use App\Domain\Shared\Audit\AuditLog;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Syndication\Reaxml\ReaxmlExporter;
use App\Domain\Verification\BuyerIdentity;
use App\Domain\Verification\DocumentCheck;
use App\Domain\Verification\Models\BuyerVerification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 17.3: rental listings and reusable online applications. */
class RentalApplicationTest extends TestCase
{
    use RefreshDatabase;

    private const HOUSE = 'http://homes.soldly.test';

    private User $landlord;

    /** @var array<string, mixed>|null */
    public ?array $result = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.platform' => 'localhost']);
        Notification::fake();
        Storage::fake('local');
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->landlord = User::factory()->create(['name' => 'Lee Landlord']);
        $test = $this;
        $this->app->instance(DocumentCheck::class, new class($test) implements DocumentCheck
        {
            public function __construct(private readonly RentalApplicationTest $test) {}

            public function available(): bool
            {
                return true;
            }

            public function start(string $reference, string $returnUrl): string
            {
                $this->test->result = ['reference' => $reference];

                return 'https://idcheck.test/start?ref='.$reference;
            }

            public function result(Request $request): ?array
            {
                return $request->input('signed') === 'yes' ? $request->only(['reference', 'verified', 'given_name', 'family_name', 'birth_year', 'provider_ref']) : null;
            }
        });
    }

    /** @param  array<string, mixed>  $attributes */
    private function rental(array $attributes = []): Listing
    {
        return Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->landlord->id, 'listing_type' => ListingType::Rental, 'status' => ListingStatus::Active,
            'street_number' => '4', 'street_name' => 'Rose Lane', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'rent_per_week' => 750, 'bond' => 3000, ...$attributes]);
    }

    private function signInAsRenter(string $email = 'rita@example.test'): void
    {
        $code = null;
        Mail::shouldReceive('raw')->once()->andReturnUsing(function (string $text) use (&$code) {
            preg_match('/\d{6}/', $text, $m);
            $code = $m[0];
        });
        $this->post(self::HOUSE.'/renter/code', ['email' => $email])->assertSessionHas('status');
        $this->post(self::HOUSE.'/renter/verify', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post(self::HOUSE.'/renter/verify', ['code' => $code])->assertSessionHasNoErrors();
    }

    /** @return array<string, mixed> */
    private function profile(): array
    {
        return ['name' => 'Rita Renter', 'mobile' => '0412 555 666', 'current_address' => '1 Old St, Dee Why', 'adults' => [['name' => 'Rita Renter'], ['name' => 'Ray Renter']],
            'children' => 1, 'pets' => [['type' => 'Dog', 'details' => 'Small, indoor']], 'employment' => [['employer' => 'Harbour Hospital', 'role' => 'Nurse', 'since' => '2022-03-01']],
            'income_per_week' => 2400, 'history' => [['address' => '1 Old St, Dee Why', 'from' => '2023-01-01', 'reference_name' => 'Dee Why Realty', 'reference_contact' => '02 9999 0000']]];
    }

    public function test_agencies_and_private_landlords_start_rental_listings_that_go_to_the_portals_as_rentals(): void
    {
        $agency = Agency::factory()->create();
        $agent = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        $this->actingAs($agent)->get('/agency/rentals/new')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('listing/new-rental'));
        $this->actingAs($agent)->post('/agency/rentals', ['street_address' => '2/10 Bay Street', 'suburb' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'property_type' => 'unit', 'rent_per_week' => 650])
            ->assertRedirect();
        $listing = Listing::acrossAgencies()->where('agency_id', $agency->id)->sole();
        $this->assertSame([ListingType::Rental, ListingStatus::Draft, '2', '10', 'Bay Street', $agent->id], [$listing->listing_type, $listing->status, $listing->unit_number, $listing->street_number, $listing->street_name, $listing->lead_agent_id]);

        $this->actingAs($this->landlord)->get('/seller/rentals/new')->assertOk(); // before they have any listing
        $this->actingAs($this->landlord)->post('/seller/rentals', ['street_address' => '4 Rose Lane', 'suburb' => 'Manly', 'state' => 'XX', 'postcode' => '2095', 'property_type' => 'house'])
            ->assertSessionHasErrors('state');
        $this->actingAs($this->landlord)->post('/seller/rentals', ['street_address' => '4 Rose Lane', 'suburb' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'property_type' => 'house'])
            ->assertRedirectContains('/seller/listings/');
        $private = Listing::acrossAgencies()->where('seller_id', $this->landlord->id)->sole();
        $this->assertSame([ListingType::Rental, null], [$private->listing_type, $private->agency_id]);

        $xml = app(ReaxmlExporter::class)->document([$this->rental()], null);
        $this->assertStringContainsString('<rental ', $xml);
        $this->assertStringContainsString('<rent period="weekly" display="yes">750</rent>', $xml);
        $this->assertStringContainsString('<bond>3000</bond>', $xml);
    }

    public function test_a_renter_saves_one_application_and_applies_for_a_home_with_it(): void
    {
        $home = $this->rental();
        $slug = substr(app(PublicListings::class)->path($home), strlen('/property/'));
        $this->get(self::HOUSE."/property/{$slug}")->assertInertia(fn (AssertableInertia $page) => $page->where('listing.listing_type', 'rental')->where('listing.offers_open', false));
        $this->get(self::HOUSE."/property/{$slug}/apply")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('renter/application')->where('signed_in', false));
        $this->post(self::HOUSE."/property/{$slug}/apply", [])->assertForbidden();

        $this->signInAsRenter();
        $this->put(self::HOUSE.'/renter/profile', ['name' => 'Rita'])->assertSessionHasErrors(['mobile', 'adults', 'income_per_week']);
        $this->put(self::HOUSE.'/renter/profile', $this->profile())->assertSessionHasNoErrors();
        $this->post(self::HOUSE.'/renter/documents', ['kind' => 'payslip', 'file' => UploadedFile::fake()->create('virus.exe', 10)])->assertSessionHasErrors('file');
        $this->post(self::HOUSE.'/renter/documents', ['kind' => 'payslip', 'file' => UploadedFile::fake()->createWithContent('payslip.pdf', "%PDF-1.7\npayslip")])->assertSessionHasNoErrors();
        $doc = RentalApplicationDocument::query()->sole();

        $this->get(self::HOUSE."/property/{$slug}/apply")->assertInertia(fn (AssertableInertia $page) => $page->where('signed_in', true)
            ->where('applicant.missing', [])->where('applicant.id_verified', false)->has('applicant.documents', 1)->where('listing.applied', false));
        $this->post(self::HOUSE."/property/{$slug}/apply", ['move_in_on' => now()->subDay()->toDateString(), 'lease_months' => 12])->assertSessionHasErrors('move_in_on');
        $this->post(self::HOUSE."/property/{$slug}/apply", ['move_in_on' => now()->addWeeks(2)->toDateString(), 'lease_months' => 12, 'message' => 'We love the garden.', 'document_ids' => [$doc->id, 999]])
            ->assertSessionHasNoErrors();
        $this->post(self::HOUSE."/property/{$slug}/apply", ['move_in_on' => now()->addWeeks(2)->toDateString(), 'lease_months' => 12])->assertSessionHasErrors('listing');

        $app = RentalApplication::query()->sole();
        $this->assertSame(['submitted', 750, [$doc->id], 'Rita Renter', 'Harbour Hospital'], [$app->status, $app->rent_per_week, $app->document_ids, $app->snapshot['name'], $app->snapshot['employment'][0]['employer']]);
        Notification::assertSentTo($this->landlord, RentalApplicationReceived::class);

        // The same details work for the next home.
        $second = $this->rental(['street_number' => '6']);
        $slug2 = substr(app(PublicListings::class)->path($second), strlen('/property/'));
        $this->post(self::HOUSE."/property/{$slug2}/apply", ['move_in_on' => now()->addMonth()->toDateString(), 'lease_months' => 6])->assertSessionHasNoErrors();
        $this->assertSame(2, RentalApplicant::query()->sole()->applications()->count());

        // Homes for sale don't take applications.
        $sale = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->landlord->id, 'listing_type' => ListingType::Sale, 'status' => ListingStatus::Active]);
        $this->get(self::HOUSE.app(PublicListings::class)->path($sale).'/apply')->assertNotFound();
    }

    public function test_the_landlord_sees_applications_and_documents_and_others_cannot(): void
    {
        $home = $this->rental();
        $slug = substr(app(PublicListings::class)->path($home), strlen('/property/'));
        $this->signInAsRenter();
        $this->put(self::HOUSE.'/renter/profile', $this->profile());
        $this->post(self::HOUSE.'/renter/documents', ['kind' => 'payslip', 'file' => UploadedFile::fake()->createWithContent('payslip.pdf', "%PDF-1.7\npayslip")]);
        $doc = RentalApplicationDocument::query()->sole();
        $this->post(self::HOUSE."/property/{$slug}/apply", ['move_in_on' => now()->addWeeks(2)->toDateString(), 'lease_months' => 12, 'document_ids' => [$doc->id]]);
        $app = RentalApplication::query()->sole();

        $base = "http://localhost/seller/listings/{$home->public_id}/applications";
        $this->actingAs($this->landlord)->get($base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('listing/applications')
            ->where('applications.0.details.name', 'Rita Renter')->where('applications.0.income_ratio', 3.2)->where('applications.0.documents.0.label', 'Payslip'));
        $file = $this->actingAs($this->landlord)->get("{$base}/{$app->id}/documents/{$doc->id}")->assertOk();
        $this->assertSame("%PDF-1.7\npayslip", $file->getContent());
        $this->assertSame(1, AuditLog::query()->where('event', 'rental.document_viewed')->count());

        $this->actingAs(User::factory()->create())->get($base)->assertForbidden(); // not this landlord's
        $other = $this->rental(['seller_id' => User::factory()->create()->id]);
        $this->actingAs($this->landlord)->get("http://localhost/seller/listings/{$other->public_id}/applications")->assertNotFound();
    }

    public function test_withdrawn_applications_have_their_documents_deleted_after_90_days(): void
    {
        $home = $this->rental();
        $slug = substr(app(PublicListings::class)->path($home), strlen('/property/'));
        $this->signInAsRenter();
        $this->put(self::HOUSE.'/renter/profile', $this->profile());
        $this->post(self::HOUSE.'/renter/documents', ['kind' => 'payslip', 'file' => UploadedFile::fake()->createWithContent('payslip.pdf', "%PDF-1.7\npayslip")]);
        $doc = RentalApplicationDocument::query()->sole();
        $this->post(self::HOUSE."/property/{$slug}/apply", ['move_in_on' => now()->addWeeks(2)->toDateString(), 'lease_months' => 12, 'document_ids' => [$doc->id]]);
        $app = RentalApplication::query()->sole();

        // Removing it from the saved list keeps it while the application is open.
        $this->delete(self::HOUSE."/renter/documents/{$doc->id}")->assertSessionHas('status');
        $this->assertNotNull($doc->refresh()->removed_at);
        $this->artisan('soldly:rentals:purge')->expectsOutputToContain('Documents deleted: 0.');
        Storage::disk((string) config('compliance.vault.disk'))->assertExists($doc->path);

        $this->post(self::HOUSE."/renter/applications/{$app->id}/withdraw")->assertSessionHas('status');
        $this->assertSame('withdrawn', $app->refresh()->status);
        $this->artisan('soldly:rentals:purge')->expectsOutputToContain('Documents deleted: 1.');
        Storage::disk((string) config('compliance.vault.disk'))->assertMissing($doc->path);
    }

    public function test_the_id_check_is_kept_as_a_result_and_reused(): void
    {
        $this->signInAsRenter();
        $this->put(self::HOUSE.'/renter/profile', $this->profile());
        $this->post(self::HOUSE.'/renter/id-check')->assertRedirectContains('https://idcheck.test/start'); // off to the provider
        $reference = (string) $this->result['reference'];
        $this->assertStringStartsWith('rental-', $reference);

        $this->post('http://localhost/webhooks/verification/document', ['signed' => 'no'])->assertStatus(401);
        $this->post('http://localhost/webhooks/verification/document', ['signed' => 'yes', 'reference' => $reference, 'verified' => true, 'given_name' => 'Rita', 'family_name' => 'Renter', 'birth_year' => 1990, 'provider_ref' => 'dvs-1'])
            ->assertOk();
        $applicant = RentalApplicant::query()->sole();
        $this->assertTrue($applicant->idVerified());
        $this->assertSame(BuyerIdentity::keysFor('rita@example.test', null)['email_hash'], $applicant->verification?->email_hash);

        // A buyer verified for an offer is already verified as a renter, and the other way round.
        BuyerVerification::query()->create([...BuyerIdentity::keysFor('sam@example.test', null), 'method' => 'connectid', 'status' => 'verified', 'verified_at' => now(), 'expires_at' => now()->addYear()]);
        $this->post(self::HOUSE.'/renter/sign-out');
        $this->signInAsRenter('sam@example.test');
        $this->assertTrue(RentalApplicant::query()->where('email', 'sam@example.test')->sole()->idVerified());
    }

    public function test_a_name_that_does_not_match_fails_the_check(): void
    {
        $this->signInAsRenter();
        $this->put(self::HOUSE.'/renter/profile', $this->profile());
        $this->post(self::HOUSE.'/renter/id-check');
        $this->post('http://localhost/webhooks/verification/document', ['signed' => 'yes', 'reference' => $this->result['reference'], 'verified' => true, 'given_name' => 'Someone', 'family_name' => 'Else', 'birth_year' => 1990, 'provider_ref' => 'x'])
            ->assertOk();
        $this->assertFalse(RentalApplicant::query()->sole()->idVerified());
        $this->assertSame('failed', BuyerVerification::query()->sole()->status);
    }
}
