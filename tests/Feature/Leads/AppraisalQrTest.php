<?php

namespace Tests\Feature\Leads;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Leads\AppraisalQr\AppraisalQrCode;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Valuation\Models\PriceEstimate;
use App\Domain\Valuation\Models\SuburbMedian;
use App\Models\User;
use Database\Seeders\StorefrontSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 45.1: Appraisal QR codes bring appraisal requests to the right agent and show which placement works. */
class AppraisalQrTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $wes;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test',
            'valuation.estimators' => ['suburb_median'], 'valuation.address.driver' => 'suburbs']);
        $this->withoutMiddleware(ThrottleRequests::class);
        Notification::fake();
        $this->seed(StorefrontSeeder::class);
        $this->agency = Agency::factory()->create(['name' => 'NorthBank Realty', 'status' => AgencyStatus::Active, 'licence_state' => 'VIC']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Pat Principal']);
        $this->wes = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Wes Agent']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'NorthBank', 'slug' => 'northbank']);
    }

    public function test_an_agent_gets_a_qr_makes_more_for_each_place_and_downloads_them(): void
    {
        $this->actingAs($this->wes)->get('/agent/appraisal-qr')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('leads/appraisal-qr')->has('codes', 1)->where('codes.0.label', 'My Appraisal QR')
                ->where('codes.0.url', fn (string $u) => str_starts_with($u, 'http://northbank.stores.soldly.test/q/')));
        $this->post('/agent/appraisal-qr', ['label' => 'Sold sign 12 Ocean Pde'])->assertSessionHasNoErrors();
        $qr = AppraisalQrCode::query()->where('label', 'Sold sign 12 Ocean Pde')->sole();
        $this->assertSame($this->wes->id, $qr->user_id);

        $this->get("/agent/appraisal-qr/{$qr->id}/download/svg")->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->assertStringStartsWith("\x89PNG", (string) $this->get("/agent/appraisal-qr/{$qr->id}/download/png")->getContent());
        $this->assertStringStartsWith('%PDF', (string) $this->get("/agent/appraisal-qr/{$qr->id}/download/pdf")->getContent());

        // Another agent can't see or download it.
        $other = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($other)->get("/agent/appraisal-qr/{$qr->id}/download/png")->assertNotFound();
        $this->actingAs($this->wes)->get('/agency/appraisal-qr')->assertForbidden();
    }

    public function test_a_scan_opens_the_estimate_and_the_appraisal_goes_to_that_agent_and_is_counted(): void
    {
        $suburb = Suburb::factory()->create(['name' => 'Geelong', 'postcode' => '3220', 'state' => 'VIC']);
        SuburbMedian::query()->create(['suburb_id' => $suburb->id, 'property_type' => 'house', 'median_price' => 800_000, 'period_end' => now()->subMonth()->toDateString(), 'source' => 'Test']);
        $this->actingAs($this->wes)->get('/agent/appraisal-qr');
        $qr = AppraisalQrCode::query()->sole();
        auth()->logout();

        $this->get('http://northbank.stores.soldly.test/q/'.$qr->code)->assertRedirect('/estimate');
        $this->get('http://northbank.stores.soldly.test/q/'.$qr->code);
        $this->assertSame(1, $qr->refresh()->scans, 'one scan a day per visitor');
        $this->get('http://northbank.stores.soldly.test/estimate')->assertInertia(fn (AssertableInertia $p) => $p->where('appraiser', 'Wes Agent'));

        $this->post('http://northbank.stores.soldly.test/estimate', ['address_ref' => 'suburb:'.$suburb->id, 'property_type' => 'house']);
        $estimate = PriceEstimate::query()->sole();
        $this->post('http://northbank.stores.soldly.test/estimate/'.$estimate->public_id.'/appraisal', ['name' => 'Olive Owner', 'email' => 'olive@owner.test', 'consent' => '1'])
            ->assertSessionHas('status', 'appraisal-requested');

        $deal = PipelineDeal::query()->sole();
        $this->assertSame([$qr->id, $this->wes->id], [$deal->appraisal_qr_id, $deal->agent_id]);
        $this->actingAs($this->wes)->get('/agent/appraisal-qr')->assertInertia(fn (AssertableInertia $p) => $p->where('codes.0.scans', 1)->where('codes.0.requests', 1)->where('codes.0.won', 0));
        // Sprint 54.1 (QA): the lead says which QR brought it in.
        $this->actingAs($this->wes)->get('/agent/new-leads')->assertInertia(fn (AssertableInertia $p) => $p->where('items.0.source', 'Appraisal request · QR: My Appraisal QR'));
    }

    public function test_codes_only_work_on_their_own_agency_site_and_removed_codes_stop(): void
    {
        $this->actingAs($this->principal)->get('/agency/appraisal-qr')->assertInertia(fn (AssertableInertia $p) => $p->where('codes.0.label', 'Agency Appraisal QR'));
        $qr = AppraisalQrCode::query()->sole();
        $this->assertNull($qr->user_id);
        $this->post('/agency/appraisal-qr', ['label' => 'Letterbox drop']);
        auth()->logout();

        $other = Agency::factory()->create();
        Storefront::query()->create(['agency_id' => $other->id, 'name' => 'Other', 'slug' => 'other']);
        $this->get('http://other.stores.soldly.test/q/'.$qr->code)->assertNotFound();

        $this->actingAs($this->principal)->delete("/agency/appraisal-qr/{$qr->id}")->assertSessionHasNoErrors();
        auth()->logout();
        $this->get('http://northbank.stores.soldly.test/q/'.$qr->code)->assertNotFound();
    }
}
