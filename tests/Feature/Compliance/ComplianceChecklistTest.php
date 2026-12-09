<?php

namespace Tests\Feature\Compliance;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Compliance\ComplianceChecklist;
use App\Domain\Compliance\Models\ComplianceItem;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Review\ListingChecks;
use App\Domain\Listing\Review\ListingReview;
use App\Domain\Listing\Review\ReviewStatus;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Shared\Audit\AuditLog;
use App\Domain\Shared\Outbox\OutboxEvent;
use App\Domain\Vault\DocumentScanner;
use App\Domain\Vault\InfectedFile;
use App\Domain\Vault\Models\Document;
use App\Domain\Vault\Models\DocumentVersion;
use App\Domain\Vault\Vault;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ComplianceChecklistTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        $this->seller = User::factory()->create(['name' => 'Sam Seller']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function listing(array $attributes = []): Listing
    {
        return Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'state' => 'NSW', 'property_type' => 'house', ...$attributes]);
    }

    private function pdf(string $name = 'contract.pdf', string $body = 'contract'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.7\n{$body}");
    }

    private function item(Listing $listing, string $rule): ComplianceItem
    {
        app(ComplianceChecklist::class)->sync($listing);

        return ComplianceItem::query()->where('listing_id', $listing->id)->where('rule', $rule)->firstOrFail();
    }

    public function test_the_checklist_follows_the_state_and_property_type(): void
    {
        $house = array_keys(ComplianceChecklist::rules($this->listing()));
        $this->assertSame(['clearance_certificate', 'nsw_contract', 'nsw_pool'], $house); // start-now items first

        $land = array_keys(ComplianceChecklist::rules($this->listing(['property_type' => 'residential_land'])));
        $this->assertSame(['clearance_certificate', 'nsw_contract'], $land); // no pool on vacant land

        $this->assertContains('wa_strata', array_keys(ComplianceChecklist::rules($this->listing(['state' => 'WA', 'property_type' => 'apartment']))));
        $this->assertNotContains('wa_strata', array_keys(ComplianceChecklist::rules($this->listing(['state' => 'WA']))));
        $this->assertSame(
            ['clearance_certificate', 'act_contract', 'act_building_enquiry', 'act_building_report', 'act_pest_report', 'act_eer'],
            array_keys(ComplianceChecklist::rules($this->listing(['state' => 'ACT']))),
        );

        // Changing state drops untouched rows that no longer apply.
        $listing = $this->listing();
        app(ComplianceChecklist::class)->sync($listing);
        $listing->update(['state' => 'VIC']);
        $this->assertSame(['clearance_certificate', 'vic_section_32', 'vic_contract'], app(ComplianceChecklist::class)->sync($listing)->keys()->all());
    }

    public function test_every_rule_in_the_config_is_complete(): void
    {
        $rules = array_merge((array) config('compliance.common'), ...array_values((array) config('compliance.states')));
        $this->assertCount(20, $rules);
        foreach ($rules as $key => $rule) {
            foreach (['label', 'about', 'who', 'when', 'consequence', 'kind', 'applies', 'source', 'checked'] as $field) {
                $this->assertNotEmpty($rule[$field] ?? null, "{$key} has no {$field}");
            }
            $this->assertArrayHasKey($rule['who'], config('compliance.who'), $key);
            $this->assertArrayHasKey($rule['when'], config('compliance.when'), $key);
            $this->assertArrayHasKey($rule['kind'], config('compliance.kinds'), $key);
            $this->assertContains($rule['gate'], [null, 'live', 'signing'], $key);
        }
    }

    public function test_the_seller_sees_the_checklist_and_uploads_documents_to_the_vault(): void
    {
        $listing = $this->listing();
        $base = "/seller/listings/{$listing->public_id}/legal";

        $this->actingAs($this->seller)->get($base)->assertInertia(fn (AssertableInertia $page) => $page
            ->component('listing/legal')
            ->has('items', 3)
            ->where('items.1.rule', 'nsw_contract')
            ->where('items.1.gate', 'live')
            ->where('items.1.problem', 'not uploaded')
            ->where('summary.done', 0)
            ->has('blocking.live', 2)
            ->where('items.0.link', 'https://www.ato.gov.au/clearancecertificate'));

        $contract = $this->item($listing, 'nsw_contract');
        $this->actingAs($this->seller)->post("{$base}/documents", ['file' => $this->pdf(), 'kind' => 'contract', 'item' => $contract->id])->assertSessionHasNoErrors();

        $contract->refresh();
        $this->assertSame('done', $contract->status);
        $document = Document::query()->sole();
        $this->assertSame($contract->document_id, $document->id);
        $this->assertSame('Contract of sale', $document->title);
        $version = DocumentVersion::query()->sole();
        $this->assertSame(hash('sha256', "%PDF-1.7\ncontract"), $version->sha256);
        $this->assertSame('seller', $version->uploaded_role);
        $this->assertSame('unscanned', $version->scan_result);
        $this->assertStringNotContainsString('contract', (string) Storage::disk('local')->get($version->path)); // stored encrypted

        // A corrected contract is a new version of the same document.
        $this->actingAs($this->seller)->post("{$base}/documents", ['file' => $this->pdf('contract-v2.pdf', 'fixed'), 'kind' => 'contract', 'item' => $contract->id])->assertSessionHasNoErrors();
        $this->assertSame(1, Document::query()->count());
        $this->assertSame(2, $document->refresh()->current?->version);

        $response = $this->actingAs($this->seller)->get("{$base}/versions/{$version->id}")->assertOk();
        $this->assertSame("%PDF-1.7\ncontract", $response->getContent());
        $this->assertStringContainsString('contract-of-sale-v1.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertTrue(AuditLog::query()->where('event', 'document.downloaded')->exists());
        $this->assertTrue(OutboxEvent::query()->where('event_type', 'compliance.item_done')->exists());

        // Removing the document puts the item back to do.
        $this->actingAs($this->seller)->delete("{$base}/documents/{$document->id}")->assertSessionHasNoErrors();
        $this->assertSame('todo', $contract->refresh()->status);
        $this->assertSoftDeleted($document);

        // Nobody else can see it.
        $other = User::factory()->create();
        $this->listing(['seller_id' => $other->id]);
        $this->actingAs($other)->get($base)->assertNotFound();
        $this->actingAs($other)->get("{$base}/versions/{$version->id}")->assertNotFound();
    }

    public function test_the_vault_rejects_files_that_are_not_documents_or_fail_the_virus_check(): void
    {
        $this->app->instance(DocumentScanner::class, new class implements DocumentScanner
        {
            public function scan(string $bytes): string
            {
                if (str_contains($bytes, 'EICAR')) {
                    throw new InfectedFile('Eicar-Test-Signature');
                }

                return 'clean';
            }
        });
        $listing = $this->listing();
        $base = "/seller/listings/{$listing->public_id}/legal";

        $this->actingAs($this->seller)->post("{$base}/documents", ['file' => UploadedFile::fake()->createWithContent('evil.pdf', 'MZ not a pdf'), 'kind' => 'contract'])
            ->assertSessionHasErrors('file');
        $this->actingAs($this->seller)->post("{$base}/documents", ['file' => $this->pdf('x.pdf', 'EICAR'), 'kind' => 'contract'])->assertSessionHasErrors('file');
        $this->assertSame(0, DocumentVersion::query()->count());
        $this->assertTrue(AuditLog::query()->where('event', 'document.rejected_infected')->exists());

        $this->actingAs($this->seller)->post("{$base}/documents", ['file' => $this->pdf(), 'kind' => 'contract'])->assertSessionHasNoErrors();
        $this->assertSame('clean', DocumentVersion::query()->sole()->scan_result);
        $this->assertNotNull(DocumentVersion::query()->sole()->scanned_at);
    }

    public function test_optional_items_can_be_marked_not_needed_with_a_reason(): void
    {
        $listing = $this->listing();
        $base = "/seller/listings/{$listing->public_id}/legal";
        $pool = $this->item($listing, 'nsw_pool');
        $contract = $this->item($listing, 'nsw_contract');

        $this->actingAs($this->seller)->put("{$base}/items/{$pool->id}", ['status' => 'not_applicable'])->assertSessionHasErrors('reason');
        $this->actingAs($this->seller)->put("{$base}/items/{$pool->id}", ['status' => 'not_applicable', 'reason' => 'No pool or spa'])->assertSessionHasNoErrors();
        $this->assertTrue($pool->refresh()->satisfied());

        $this->actingAs($this->seller)->put("{$base}/items/{$contract->id}", ['status' => 'not_applicable', 'reason' => 'Not needed'])->assertSessionHasErrors('status');
        $this->actingAs($this->seller)->put("{$base}/items/{$contract->id}", ['status' => 'done'])->assertSessionHasErrors('status'); // needs the document
        $this->actingAs($this->seller)->put("{$base}/items/{$contract->id}", ['status' => 'ordered'])->assertSessionHasNoErrors();
        $this->assertSame('ordered', $contract->refresh()->status);

        $this->assertSame([['rule' => 'nsw_contract', 'label' => 'Contract for sale, with the prescribed documents', 'problem' => 'not uploaded']], app(ComplianceChecklist::class)->blocking($listing, 'live'));
    }

    public function test_a_nsw_listing_cannot_be_approved_without_its_contract_unless_staff_record_why(): void
    {
        $listing = $this->listing(['status' => ListingStatus::PendingApproval]);
        $review = ListingReview::query()->create(['listing_id' => $listing->id, 'status' => ReviewStatus::Pending, 'checks' => app(ListingChecks::class)->run($listing), 'submitted_at' => now(), 'due_at' => now()->addDay()]);
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();

        $checks = collect($review->checks)->keyBy('key');
        $this->assertFalse($checks['disclosure']['passed']);
        $this->assertStringContainsString('Needed before it goes live: Contract for sale', (string) $checks['disclosure']['detail']);

        $this->actingAs($admin)->get('/admin/approvals')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('pending.0.compliance.blocking', 2)
            ->where('pending.0.compliance.can_override', true));

        $this->actingAs($admin)->post("/admin/approvals/{$review->id}/approve")->assertSessionHasErrors('compliance');
        $this->assertSame(ListingStatus::PendingApproval, $listing->refresh()->status);

        $this->actingAs($admin)->post("/admin/approvals/{$review->id}/approve", ['compliance_override' => 'short'])->assertSessionHasErrors('override_reason');
        $this->actingAs($admin)->post("/admin/approvals/{$review->id}/approve", ['compliance_override' => 'Contract seen by email from the seller\'s solicitor; upload to follow.'])
            ->assertSessionHasNoErrors();
        $this->assertSame(ListingStatus::Active, $listing->refresh()->status);
        $this->assertNotNull($this->item($listing, 'nsw_contract')->overridden_at);
        $this->assertSame(2, AuditLog::query()->where('event', 'compliance.overridden')->count());
    }

    public function test_only_an_agency_principal_can_let_an_agency_listing_through(): void
    {
        $agency = Agency::factory()->create();
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create(['name' => 'Pat Principal']);
        $agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $listing = Listing::factory()->create(['agency_id' => $agency->id, 'lead_agent_id' => $agent->id, 'state' => 'NSW', 'property_type' => 'house']);
        $contract = $this->item($listing, 'nsw_contract');

        $this->actingAs($agent)->get("/agent/listings/{$listing->public_id}/legal")->assertInertia(fn (AssertableInertia $page) => $page->where('items.1.can_override', false));
        $this->actingAs($agent)->post("/agent/listings/{$listing->public_id}/legal/items/{$contract->id}/override", ['override_reason' => 'The vendor promised it tomorrow.'])
            ->assertSessionHasErrors('override');

        $this->actingAs($principal)->get("/agency/listings/{$listing->public_id}/legal")->assertInertia(fn (AssertableInertia $page) => $page->where('items.1.can_override', true));
        $this->actingAs($principal)->post("/agency/listings/{$listing->public_id}/legal/items/{$contract->id}/override", ['override_reason' => 'Off-market sale to a known buyer; contract prepared by their solicitor.'])
            ->assertSessionHasNoErrors();
        $this->actingAs($principal)->get("/agency/listings/{$listing->public_id}/legal")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('items.1.overridden.by', 'Pat Principal')
            ->where('items.1.problem', 'not uploaded'));
        $this->assertSame(['nsw_pool'], array_column(app(ComplianceChecklist::class)->blocking($listing, 'live'), 'rule'));
    }

    public function test_the_act_needs_the_energy_rating_on_the_listing_and_fresh_reports(): void
    {
        $listing = $this->listing(['state' => 'ACT', 'energy_rating' => null, 'listed_at' => null]);
        $checklist = app(ComplianceChecklist::class);
        $vault = app(Vault::class);

        foreach (['act_contract' => 'contract', 'act_building_enquiry' => 'certificate', 'act_pest_report' => 'pest_report', 'act_eer' => 'eer'] as $rule => $kind) {
            $checklist->attach($this->item($listing, $rule), $vault->store($listing, "%PDF-1.7\n{$rule}", "{$rule}.pdf", $kind, null, $this->seller), $this->seller);
        }
        $old = $vault->store($listing, "%PDF-1.7\nreport", 'report.pdf', 'building_report', null, $this->seller, ['issued_on' => now()->subMonths(4)->toDateString()]);
        $checklist->attach($this->item($listing, 'act_building_report'), $old, $this->seller);

        $blocking = collect($checklist->blocking($listing, 'live'))->pluck('problem', 'rule')->all();
        $this->assertSame([
            'act_building_report' => 'more than 3 months old when first advertised; get a new report',
            'act_eer' => 'add the energy rating to the listing',
        ], $blocking);

        $listing->update(['energy_rating' => 6.5]);
        $fresh = $vault->store($listing, "%PDF-1.7\nnew report", 'report2.pdf', 'building_report', $old->document, $this->seller, ['issued_on' => now()->subWeeks(2)->toDateString()]);
        $checklist->attach($this->item($listing, 'act_building_report'), $fresh, $this->seller);
        $this->assertSame([], $checklist->blocking($listing->refresh(), 'live'));
    }

    public function test_live_listings_without_their_documents_show_on_the_dashboard(): void
    {
        $agency = Agency::factory()->create();
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        $nsw = Listing::factory()->active()->create(['agency_id' => $agency->id, 'state' => 'NSW', 'property_type' => 'residential_land']);
        $vic = Listing::factory()->create(['agency_id' => $agency->id, 'state' => 'VIC', 'status' => ListingStatus::Active, 'listed_at' => now()->subDays(15)]);
        Listing::factory()->create(['agency_id' => $agency->id, 'state' => 'VIC', 'status' => ListingStatus::Active, 'listed_at' => now()->subDays(3)]);

        $actions = [];
        $this->actingAs($principal)->get('/agency')->assertInertia(function (AssertableInertia $page) use (&$actions) {
            $actions = $page->toArray()['props']['actions'];
        });
        $keys = collect($actions)->filter(fn (array $a) => str_starts_with($a['key'], 'compliance-'));
        $this->assertSame([
            "compliance-{$nsw->id}-nsw_contract",
            "compliance-{$vic->id}-vic_section_32",
        ], $keys->pluck('key')->values()->all());
        $this->assertSame('Advertised without the Contract for sale, with the prescribed documents', $keys->first()['title']);
        $this->assertSame("/agency/listings/{$nsw->public_id}/legal", $keys->first()['href']);
    }

    public function test_a_victorian_auction_needs_the_section_32_fourteen_days_before(): void
    {
        $agency = Agency::factory()->create();
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        $auction = Listing::factory()->create(['agency_id' => $agency->id, 'state' => 'VIC', 'status' => ListingStatus::Active, 'listed_at' => now()->subDays(2),
            'sale_method' => SaleMethod::Auction, 'auction_at' => now()->addDays(10)]);
        $later = Listing::factory()->create(['agency_id' => $agency->id, 'state' => 'VIC', 'status' => ListingStatus::Active, 'listed_at' => now()->subDays(20),
            'sale_method' => SaleMethod::Auction, 'auction_at' => now()->addDays(30)]);

        $this->assertSame([$auction->id], array_map(fn (array $o) => $o['listing']->id, app(ComplianceChecklist::class)->overdue([$auction->id, $later->id])));
        $this->actingAs($principal)->get('/agency')->assertInertia(fn (AssertableInertia $page) => $page->where('actions', fn ($actions) => collect($actions)
            ->contains(fn ($a) => $a['key'] === "compliance-{$auction->id}-vic_section_32" && str_contains($a['title'], 'auction is less than 14 days away'))));

        // Agencies see each listing's checklist on the offers page.
        AgencySubscription::query()->create(['agency_id' => $agency->id, 'agency_plan_id' => $this->seedPlans()->id, 'interval' => BillingInterval::Month, 'status' => SubscriptionStatus::Active]);
        $this->actingAs($principal)->get('/agency/offers')->assertInertia(fn (AssertableInertia $page) => $page->where('listings.0.legal.total', 3));
    }

    private function seedPlans(): AgencyPlan
    {
        $this->seed(AgencyPlanSeeder::class);

        return AgencyPlan::query()->where('slug', 'pro')->firstOrFail();
    }

    public function test_the_studio_links_to_the_checklist(): void
    {
        $listing = $this->listing();

        $this->actingAs($this->seller)->get("/seller/listings/{$listing->public_id}/edit")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('legal.total', 3)
            ->where('legal.blocking_live', 2));
    }
}
