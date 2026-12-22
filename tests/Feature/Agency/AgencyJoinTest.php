<?php

namespace Tests\Feature\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Notifications\NewAgencySignedUp;
use App\Domain\Agency\Onboarding\AbnLookup;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AgencyJoinTest extends TestCase
{
    use RefreshDatabase;

    private const ABN = '51 824 753 556'; // the ATO's published example ABN

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AgencyPlanSeeder::class);
        Notification::fake();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return [
            'plan' => 'pro',
            'interval' => 'month',
            'agency_name' => 'Harbour Realty',
            'abn' => self::ABN,
            'legal_name' => 'Harbour Realty Pty Ltd',
            'gst_registered' => true,
            'licence_number' => 'abc-12345',
            'licence_state' => 'NSW',
            'phone' => '02 9000 1234',
            'terms' => true,
            'name' => 'Pat Principal',
            'email' => 'pat@harbour.test',
            'password' => 'a-long-Passw0rd!',
            'password_confirmation' => 'a-long-Passw0rd!', 'email_code' => '123456',
            ...$overrides,
        ];
    }

    private function abr(array $body): void
    {
        config(['services.abr.guid' => 'guid-123']);
        Http::fake(['abr.business.gov.au/*' => Http::response('c('.json_encode($body).')')]);
    }

    public function test_abn_check_digits(): void
    {
        $this->assertSame('51824753556', AbnLookup::normalise(self::ABN));
        $this->assertNull(AbnLookup::normalise('51 824 753 557'));
        $this->assertNull(AbnLookup::normalise('1234'));
        $this->assertSame('51 824 753 556', AbnLookup::format('51824753556'));
    }

    public function test_abn_lookup_reads_the_abr_answer(): void
    {
        $this->abr(['Abn' => '51824753556', 'AbnStatus' => 'Active', 'EntityName' => 'HARBOUR REALTY PTY LTD', 'Gst' => '2010-07-01', 'BusinessName' => ['Harbour Realty'], 'AddressState' => 'NSW', 'AddressPostcode' => '2000', 'Message' => '']);

        $this->getJson('http://localhost/agencies/abn?abn='.urlencode(self::ABN))
            ->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('details.entity_name', 'HARBOUR REALTY PTY LTD')
            ->assertJsonPath('details.gst_registered', true)
            ->assertJsonPath('details.business_names.0', 'Harbour Realty');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'abn=51824753556') && str_contains($r->url(), 'guid=guid-123'));

        $this->getJson('http://localhost/agencies/abn?abn=123')->assertJsonPath('valid', false)->assertJsonPath('details', null);
    }

    public function test_without_an_abr_guid_lookups_are_skipped(): void
    {
        Http::fake();
        $this->assertNull(app(AbnLookup::class)->lookup(self::ABN));
        Http::assertNothingSent();
    }

    public function test_join_page_lists_plans(): void
    {
        $this->get('http://localhost/agencies/join?plan=starter&interval=year')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('platform/join')
            ->has('plans', 3)
            ->where('selectedPlan', 'starter')
            ->where('interval', 'year'));
    }

    public function test_an_agency_starts_a_card_free_trial(): void
    {
        $this->post('http://localhost/agencies/join', $this->form())->assertRedirect(route('agencies.join.thanks'));

        $user = User::query()->where('email', 'pat@harbour.test')->sole();
        $this->assertAuthenticatedAs($user);
        $agency = Agency::query()->sole();
        $this->assertSame('Harbour Realty', $agency->name);
        $this->assertSame('harbour-realty', $agency->slug);
        $this->assertSame('51 824 753 556', $agency->abn);
        $this->assertSame('ABC-12345', $agency->licence_number);
        $this->assertSame(AgencyStatus::Pending, $agency->status);
        $this->assertFalse($agency->isLicenceVerified());
        $this->assertNull($agency->abn_verified_at);
        $this->assertSame(AgencyRole::Principal, $user->roleIn($agency));
        $this->assertSame('harbour-realty', $agency->storefront?->slug);

        $subscription = $agency->subscription;
        $this->assertNotNull($subscription);
        $this->assertSame(SubscriptionStatus::Trialing, $subscription->status);
        $this->assertSame('pro', $subscription->plan->slug);
        $this->assertSame(14, $subscription->trialDaysLeft());
        $this->assertFalse($subscription->hasCard());
        $this->assertTrue($agency->canStartNewListings());
        $this->assertFalse($agency->canPublishToPortals());

        Notification::assertSentTo(new AnonymousNotifiable, NewAgencySignedUp::class);
        $this->get('http://localhost/agency/setup')->assertOk(); // email confirmed by the code at sign-up (Sprint 53.2)
    }

    public function test_the_abr_fills_in_the_legal_name_and_gst(): void
    {
        $this->abr(['Abn' => '51824753556', 'AbnStatus' => 'Active', 'EntityName' => 'HARBOUR HOLDINGS PTY LTD', 'Gst' => null, 'Message' => '']);

        $this->post('http://localhost/agencies/join', $this->form())->assertRedirect();

        $agency = Agency::query()->sole();
        $this->assertSame('HARBOUR HOLDINGS PTY LTD', $agency->legal_name);
        $this->assertFalse($agency->gst_registered);
        $this->assertNotNull($agency->abn_verified_at);
    }

    public function test_cancelled_and_invalid_abns_are_refused(): void
    {
        $this->post('http://localhost/agencies/join', $this->form(['abn' => '12 345 678 901']))->assertSessionHasErrors('abn');

        $this->abr(['Abn' => '51824753556', 'AbnStatus' => 'Cancelled', 'EntityName' => 'OLD CO', 'Message' => '']);
        $this->post('http://localhost/agencies/join', $this->form())->assertSessionHasErrors('abn');

        $this->assertSame(0, Agency::query()->count());
        $this->assertSame(0, User::query()->count());
    }

    public function test_required_fields_and_terms(): void
    {
        $this->post('http://localhost/agencies/join', $this->form(['terms' => false, 'licence_number' => '', 'plan' => 'gold']))
            ->assertSessionHasErrors(['terms', 'licence_number', 'plan']);
    }

    public function test_a_signed_in_person_can_start_an_agency_without_a_new_account(): void
    {
        $user = User::factory()->create();
        $form = $this->form(['agency_name' => 'Admin']);
        unset($form['name'], $form['email'], $form['password'], $form['password_confirmation']);

        $this->actingAs($user)->post('http://localhost/agencies/join', $form)->assertRedirect(route('agencies.join.thanks'));

        $agency = Agency::query()->sole();
        $this->assertSame('admin-agency', $agency->slug); // reserved sub-domain avoided
        $this->assertSame(AgencyRole::Principal, $user->roleIn($agency));
        $this->actingAs($user)->get('http://localhost/agency/setup')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/setup')
            ->where('agency.name', 'Admin')
            ->where('subscription.status', 'trialing')
            ->where('canEdit', true));
    }

    public function test_soldlys_own_sub_domains_are_never_given_to_an_agency(): void
    {
        // Storefronts directly under the platform domain (Sprint 18.8): homes. and developers. stay SoldSolo's.
        config(['soldly.domains.storefront_base' => 'soldly.test', 'soldly.domains.house' => 'homes.soldly.test',
            'soldly.domains.developers' => 'portal-dev.soldly.test']);

        $user = User::factory()->create();
        $form = $this->form(['agency_name' => 'Homes']);
        unset($form['name'], $form['email'], $form['password'], $form['password_confirmation']);
        $this->actingAs($user)->post('http://localhost/agencies/join', $form)->assertRedirect(route('agencies.join.thanks'));
        $this->assertSame('homes-agency', Agency::query()->sole()->slug);

        $other = User::factory()->create();
        $form['agency_name'] = 'Portal Dev';
        $this->actingAs($other)->post('http://localhost/agencies/join', $form)->assertRedirect(route('agencies.join.thanks'));
        $this->assertSame('portal-dev-agency', Agency::query()->latest('id')->first()?->slug);
    }

    public function test_bots_filling_the_hidden_field_get_nothing(): void
    {
        $this->post('http://localhost/agencies/join', $this->form(['website' => 'spam.example']))->assertRedirect();
        $this->assertSame(0, Agency::query()->count());
    }
}
