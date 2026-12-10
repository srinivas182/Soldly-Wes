<?php

namespace Tests\Feature\Rental;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Rental\Handoff\TenancyHandoff;
use App\Domain\Rental\Models\RentalApplicant;
use App\Domain\Rental\Models\RentalApplication;
use App\Domain\Rental\Models\RentalApplicationDocument;
use App\Domain\Rental\Notifications\RentalApplicationDecided;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 17.4: shortlist, compare, approve or decline, documents deleted, hand-off to property management. */
class TenantSelectionTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $agent;

    private Listing $home;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        Notification::fake();
        Storage::fake('local');
        $this->agency = Agency::factory()->create();
        $this->agent = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->home = Listing::factory()->create(['agency_id' => $this->agency->id, 'seller_id' => null, 'lead_agent_id' => $this->agent->id, 'listing_type' => ListingType::Rental,
            'status' => ListingStatus::Active, 'street_number' => '4', 'street_name' => 'Rose Lane', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'rent_per_week' => 800, 'bond' => 3200]);
    }

    private function application(string $name, int $income, bool $verified = false): RentalApplication
    {
        $applicant = RentalApplicant::query()->create(['email' => strtolower(explode(' ', $name)[0]).'@example.test', 'name' => $name, 'mobile' => '0400 000 000']);
        $doc = RentalApplicationDocument::query()->create(['rental_applicant_id' => $applicant->id, 'kind' => 'payslip', 'original_name' => 'p.pdf', 'mime' => 'application/pdf',
            'size_bytes' => 3, 'disk' => 'local', 'path' => "rental-applicants/{$applicant->id}/p.bin"]);
        Storage::disk('local')->put($doc->path, 'enc');

        return RentalApplication::query()->create(['listing_id' => $this->home->id, 'rental_applicant_id' => $applicant->id, 'agency_id' => $this->agency->id, 'status' => 'submitted',
            'snapshot' => ['name' => $name, 'email' => $applicant->email, 'mobile' => '0400 000 000', 'adults' => [['name' => $name]], 'children' => 0, 'income_per_week' => $income,
                'history' => [['address' => '1 Old St', 'reference_name' => 'Agent', 'reference_contact' => '02 1234 5678']], 'pets' => [['type' => '<script>alert(1)</script>']]],
            'document_ids' => [$doc->id], 'move_in_on' => now()->addWeeks(2)->toDateString(), 'lease_months' => 12, 'rent_per_week' => 800, 'id_verified' => $verified, 'submitted_at' => now()]);
    }

    private function base(): string
    {
        return "/agency/listings/{$this->home->public_id}/applications";
    }

    public function test_shortlist_compare_approve_and_let_the_others_know_kindly(): void
    {
        $ann = $this->application('Ann Able', 2800, true);
        $bob = $this->application('Bob Bright', 2000);
        $cat = $this->application('Cat Cole', 1500);
        app(CurrentAgency::class)->set($this->agency, AgencyRole::Principal);

        $this->actingAs($this->agent)->post("{$this->base()}/{$ann->id}/shortlist", ['on' => true])->assertSessionHas('status');
        $this->actingAs($this->agent)->post("{$this->base()}/{$bob->id}/shortlist", ['on' => true]);
        $this->actingAs($this->agent)->get($this->base())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('listing/applications')
            ->where('agency', true)->where('applications.0.status', 'shortlisted')->where('applications.0.income_ratio', 3.5)->where('applications.0.references', 1)
            ->where('applications.2.status', 'submitted')->has('providers', 2)->where('providers.0.available', false));

        $this->actingAs($this->agent)->post("{$this->base()}/{$ann->id}/approve", ['message' => 'Lease signing on Friday at 10am.', 'off_market' => true, 'decline_others' => true])
            ->assertSessionHas('status');
        $this->assertSame(['approved', 'declined', 'declined'], [$ann->refresh()->status, $bob->refresh()->status, $cat->refresh()->status]);
        $this->assertSame(ListingStatus::Leased, $this->home->refresh()->status);

        $sent = [];
        Notification::assertSentTo(new AnonymousNotifiable, RentalApplicationDecided::class, function (RentalApplicationDecided $n, array $c, AnonymousNotifiable $to) use (&$sent) {
            $mail = $n->toMail($to);
            $sent[$to->routes['mail']] = $mail->subject.' | '.implode(' ', $mail->introLines);

            return true;
        });
        $this->assertStringContainsString('Lease signing on Friday at 10am.', $sent['ann@example.test']);
        $this->assertStringContainsString('another applicant was chosen', $sent['bob@example.test']);
        $this->assertStringNotContainsString('income', strtolower($sent['cat@example.test'])); // never the reasons

        // Every decision starts the 90-day clock on the documents.
        foreach ([$ann, $bob, $cat] as $a) {
            $this->assertTrue(RentalApplicationDocument::query()->findOrFail($a->document_ids[0])->delete_after?->between(now()->addDays(89), now()->addDays(91)));
        }
        $this->travel(91)->days();
        $this->artisan('soldly:rentals:purge')->expectsOutputToContain('Documents deleted: 3.');
        $this->assertSame(0, RentalApplicationDocument::query()->whereNull('file_deleted_at')->count());

        // Decisions can't be made twice.
        $this->actingAs($this->agent)->post("{$this->base()}/{$bob->id}/approve")->assertStatus(422);
    }

    public function test_a_single_decline_keeps_the_note_private(): void
    {
        $bob = $this->application('Bob Bright', 2000);
        app(CurrentAgency::class)->set($this->agency, AgencyRole::Principal);
        $this->actingAs($this->agent)->post("{$this->base()}/{$bob->id}/decline", ['note' => 'Income too low for the rent.'])->assertSessionHas('status');
        $this->assertSame(['declined', 'Income too low for the rent.'], [$bob->refresh()->status, $bob->decision_message]);
        Notification::assertSentTo(new AnonymousNotifiable, RentalApplicationDecided::class, function (RentalApplicationDecided $n, array $c, AnonymousNotifiable $to) {
            return ! str_contains(implode(' ', $n->toMail($to)->introLines), 'Income too low');
        });
        $this->assertSame(ListingStatus::Active, $this->home->refresh()->status);
    }

    public function test_approved_tenancies_go_to_property_management_or_download_as_a_summary(): void
    {
        $ann = $this->application('Ann Able', 2800, true);
        app(CurrentAgency::class)->set($this->agency, AgencyRole::Principal);
        $this->actingAs($this->agent)->post("{$this->base()}/{$ann->id}/approve", ['off_market' => false]);

        $csv = (string) $this->actingAs($this->agent)->get("{$this->base()}/{$ann->id}/tenancy.csv")->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->getContent();
        $this->assertStringContainsString('"Tenant name","Ann Able"', $csv);
        $this->assertStringContainsString('"Tenancy rent amount",800', $csv);
        $this->assertStringContainsString('"Tenancy end date",'.now()->addWeeks(2)->addMonths(12)->subDay()->toDateString(), $csv);

        // Not connected yet: available soon.
        $this->actingAs($this->agent)->post("{$this->base()}/{$ann->id}/handoff", ['provider' => 'propertyme'])->assertSessionHas('status', 'Not sent: PropertyMe is not connected yet.');

        config(['tenancy.providers.propertyme.client_id' => 'id', 'tenancy.providers.propertyme.client_secret' => 'secret', 'tenancy.providers.propertyme.base_url' => 'https://pme.test/api']);
        Http::fake([
            'pme.test/api/oauth/token' => Http::response(['access_token' => 'tok']),
            'pme.test/api/v1/contacts' => Http::response(['id' => 'c-1'], 201),
            'pme.test/api/v1/tenancies' => Http::response(['id' => 't-9'], 201),
        ]);
        $this->actingAs($this->agent)->post("{$this->base()}/{$ann->id}/handoff", ['provider' => 'propertyme'])->assertSessionHas('status', 'Sent to PropertyMe.');
        $handoff = TenancyHandoff::query()->sole();
        $this->assertSame(['sent', 't-9'], [$handoff->status, $handoff->remote_id]);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1/tenancies') && $r['rent_amount'] === 800 && $r['tenant_contact_id'] === 'c-1'
            && $r['property']['street'] === 'Rose Lane' && $r->hasHeader('Authorization', 'Bearer tok'));

        // Private landlords don't hand off; other agencies can't see it.
        $other = User::factory()->memberOf(Agency::factory()->create(), AgencyRole::Principal)->create();
        $this->actingAs($other)->get($this->base())->assertNotFound();
    }
}
