<?php

namespace Tests\Feature\Geo;

use App\Domain\Geo\Models\Suburb;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImportSuburbsTest extends TestCase
{
    use RefreshDatabase;

    private function csv(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'suburbs').'.csv';
        file_put_contents($path, $contents);

        return $path;
    }

    public function test_imports_suburbs_with_column_aliases_and_skips_bad_rows(): void
    {
        $path = $this->csv(implode("\n", [
            'Locality,Postcode,State,Lat,Long',
            'SEAVIEW,4561,qld,-26.65,153.10',
            'Parkside,800,NT,-12.46,130.84',
            'Nowhere,ABCD,QLD,,',
            'Bad State,4000,XX,,',
            ',4000,QLD,,',
        ]));

        $this->artisan('soldly:suburbs:import', ['file' => $path])
            ->expectsOutputToContain('Imported 2 new and updated 0 suburbs. Skipped 3 rows')
            ->assertSuccessful();

        $seaview = Suburb::query()->where('name', 'Seaview')->firstOrFail();
        $this->assertSame('QLD', $seaview->state);
        $this->assertSame('seaview-qld-4561', $seaview->slug);
        $this->assertSame('Seaview QLD 4561', $seaview->label());
        $this->assertSame('0800', Suburb::query()->where('name', 'Parkside')->value('postcode'));
    }

    public function test_running_again_updates_instead_of_duplicating(): void
    {
        $first = $this->csv("suburb,postcode,state,latitude,longitude\nSeaview,4561,QLD,-26.65,153.10\n");
        $second = $this->csv("suburb,postcode,state,latitude,longitude\nSeaview,4561,QLD,-26.66,153.11\n");

        $this->artisan('soldly:suburbs:import', ['file' => $first])->assertSuccessful();
        $this->artisan('soldly:suburbs:import', ['file' => $second])->assertSuccessful();

        $this->assertSame(1, Suburb::query()->count());
        $this->assertEqualsWithDelta(-26.66, (float) Suburb::query()->value('latitude'), 0.0001);
    }

    public function test_fails_clearly_without_required_columns(): void
    {
        $path = $this->csv("name,state\nSeaview,QLD\n");

        $this->artisan('soldly:suburbs:import', ['file' => $path])
            ->expectsOutputToContain('The suburb list needs a postcode column.')
            ->assertFailed();
    }

    public function test_fails_clearly_when_the_file_is_missing(): void
    {
        $this->artisan('soldly:suburbs:import', ['file' => '/nope/missing.csv'])->assertFailed();
    }
}
