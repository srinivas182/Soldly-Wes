<?php

namespace Tests\Feature\Valuation;

use App\Domain\Geo\Models\Suburb;
use App\Domain\Valuation\Models\SuburbMedian;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ImportCommandsTest extends TestCase
{
    use RefreshDatabase;

    private function file(string $contents, string $ext = 'csv'): string
    {
        $path = tempnam(sys_get_temp_dir(), 'imp').'.'.$ext;
        file_put_contents($path, $contents);

        return $path;
    }

    public function test_imports_suburb_medians_with_their_source_and_skips_bad_rows(): void
    {
        $suburb = Suburb::factory()->create(['name' => 'Seaview', 'postcode' => '3999', 'state' => 'VIC']);
        $csv = $this->file("Suburb,State,Postcode,Property Type,Median Price,Sales Count,Period End\n"
            ."Seaview,VIC,3999,house,\"$1,050,000\",42,2026-09-30\n"
            ."Seaview,VIC,3999,unit,640000,18,2026-09-30\n"
            ."Nowhere,VIC,3000,house,500000,1,2026-09-30\n"
            ."Seaview,VIC,3999,castle,500000,1,2026-09-30\n");

        $this->artisan('soldly:medians:import', ['file' => $csv, '--source' => 'Victorian Property Sales Report Q3 2026'])
            ->expectsOutput('Imported 2 medians, skipped 2 rows (unknown suburb, type or price).')
            ->assertSuccessful();

        $house = SuburbMedian::query()->where('property_type', 'house')->sole();
        $this->assertSame($suburb->id, $house->suburb_id);
        $this->assertSame(1050000, $house->median_price);
        $this->assertSame('Victorian Property Sales Report Q3 2026', $house->source);

        // Re-running updates rather than duplicating.
        $this->artisan('soldly:medians:import', ['file' => $csv, '--source' => 'Updated'])->assertSuccessful();
        $this->assertSame(2, SuburbMedian::query()->count());
    }

    public function test_medians_import_needs_a_source(): void
    {
        $this->artisan('soldly:medians:import', ['file' => $this->file("a\n")])->assertFailed();
    }

    public function test_imports_gnaf_core_into_the_address_index(): void
    {
        config(['valuation.meilisearch.host' => 'http://meili.test']);
        Http::fake(['meili.test/*' => Http::response(['taskUid' => 1], 202)]);
        $psv = $this->file("ADDRESS_DETAIL_PID|ADDRESS_LABEL|LOCALITY_NAME|STATE|POSTCODE|ALIAS_PRINCIPAL|LATITUDE|LONGITUDE\n"
            ."GAVIC1|7 ELM COURT, SEAVIEW VIC 3999|SEAVIEW|VIC|3999|P|-37.8|145.1\n"
            ."GAVIC2|7A ELM CT, SEAVIEW VIC 3999|SEAVIEW|VIC|3999|A|-37.8|145.1\n"
            ."GAVIC3|UNIT 2, 10 BAY STREET, SEAVIEW VIC 3999|SEAVIEW|VIC|3999|P||\n", 'psv');

        $this->artisan('soldly:gnaf:import', ['file' => $psv, '--batch' => 1])->assertSuccessful();

        $sent = Http::recorded()->map(fn ($pair) => $pair[0])->filter(fn ($r) => str_contains($r->url(), '/documents'));
        $this->assertCount(2, $sent);
        $first = $sent->first()?->data()[0];
        $this->assertSame(['id' => 'GAVIC1', 'street_address' => '7 Elm Court', 'locality' => 'Seaview', 'state' => 'VIC', 'postcode' => '3999', 'latitude' => -37.8, 'longitude' => 145.1], $first);
        $this->assertSame('Unit 2, 10 Bay Street', $sent->last()?->data()[0]['street_address']);
    }

    public function test_gnaf_import_needs_search_configured_and_the_right_file(): void
    {
        config(['valuation.meilisearch.host' => null]);
        $this->artisan('soldly:gnaf:import', ['file' => '/nope'])->assertFailed();

        config(['valuation.meilisearch.host' => 'http://meili.test']);
        Http::fake();
        $this->artisan('soldly:gnaf:import', ['file' => $this->file("WRONG|HEADER\n", 'psv')])->assertFailed();
    }
}
