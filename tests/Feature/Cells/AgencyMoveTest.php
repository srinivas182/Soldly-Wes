<?php

namespace Tests\Feature\Cells;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Cells\Directory;
use App\Domain\Cells\Move\AgencyExport;
use App\Domain\Cells\Move\AgencyImport;
use App\Domain\Cells\Move\MoveFile;
use App\Domain\Cells\Move\SchemaGraph;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Listing\Models\Listing;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Sprint 49.4: moving an agency between cells. */
class AgencyMoveTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private Agency $other;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cell.id' => null, 'soldly.domains.storefront_base' => 'stores.soldsolo.test', 'cell.move_disk' => 'local']);
        Storage::fake('local');
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        $this->other = Agency::factory()->create(['name' => 'Other Realty']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['email' => 'pat@harbour.test']);
        $listings = Listing::factory()->count(3)->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->principal->id]);
        Enquiry::factory()->count(2)->create(['agency_id' => $this->agency->id, 'listing_id' => $listings[0]->id]);
        Listing::factory()->count(2)->create(['agency_id' => $this->other->id]);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
    }

    /** Removes the agency's records, as if this database were the cell it is moving to. */
    private function forget(array $export): void
    {
        $order = array_reverse(app(SchemaGraph::class)->insertOrder()['order']);
        DB::statement('SET CONSTRAINTS ALL DEFERRED');
        foreach ($order as $table) {
            $ids = array_filter(array_map(fn ($r) => $r['id'] ?? null, $export['owned'][$table] ?? []));
            if ($ids !== []) {
                DB::table($table)->whereIn('id', $ids)->delete();
            }
        }
    }

    public function test_an_agency_moves_whole_and_nothing_of_another_agency_goes_with_it(): void
    {
        $this->artisan('soldly:cells:export-agency', ['agency' => $this->agency->id])->assertSuccessful();
        $this->assertSame('moving', $this->agency->fresh()?->cell_move_status);
        $path = (string) collect(Storage::disk('local')->files('cell-moves'))->first();
        $export = MoveFile::read($path);

        $this->assertSame(3, $export['manifest']['tables']['listings']['rows']);
        $this->assertSame(2, $export['manifest']['tables']['enquiries']['rows']);
        $this->assertSame(1, $export['manifest']['tables']['agency_user']['rows']);
        $this->assertNotContains($this->other->id, array_column($export['owned']['listings'], 'agency_id'), 'Another agency\'s listings never go with it.');
        $this->assertContains((string) $this->principal->id, array_map('strval', array_column($export['needed']['users'], 'id')), 'Its people are copied as linked records.');

        // The cell it joins.
        $this->forget($export);
        DB::table('users')->where('id', $this->principal->id)->delete();
        $existing = User::factory()->create(['email' => 'PAT@harbour.test']); // already has an account there
        config(['cell.id' => '2']);
        $result = app(AgencyImport::class)->import($export);

        $this->assertSame(1, $result['people_matched']);
        $this->assertSame(3, Listing::acrossAgencies()->where('agency_id', $this->agency->id)->count());
        $this->assertSame(3, Listing::acrossAgencies()->where('agency_id', $this->agency->id)->where('lead_agent_id', $existing->id)->count(), 'Moved records point at the existing account.');
        $this->assertSame(2, Enquiry::acrossAgencies()->where('agency_id', $this->agency->id)->count());
        $this->assertNull(DB::table('agencies')->where('id', $this->agency->id)->value('cell_move_status'));
        $this->assertTrue(DB::table('agency_user')->where('agency_id', $this->agency->id)->where('user_id', $existing->id)->exists());

        $directory = app(Directory::class);
        $this->assertSame('2', $directory->cellForHost('harbour.stores.soldsolo.test'));
        $this->assertSame('2', $directory->cellsForEmail('pat@harbour.test')[0]);
        $this->assertTrue(DB::table('cell_agencies')->where('agency_id', $this->agency->id)->where('cell_id', '2')->exists());
        $this->assertFalse(DB::table('cell_agencies')->where('agency_id', $this->agency->id)->where('cell_id', '1')->exists());
    }

    public function test_a_damaged_or_repeated_import_changes_nothing(): void
    {
        $export = app(AgencyExport::class)->collect($this->agency->id);
        config(['cell.id' => '2']);
        $this->expectExceptionMessage('already in this cell');
        app(AgencyImport::class)->import($export);
    }

    public function test_a_damaged_file_is_refused(): void
    {
        $export = app(AgencyExport::class)->collect($this->agency->id);
        $this->forget($export);
        $export['owned']['listings'][0]['headline'] = 'Tampered';
        config(['cell.id' => '2']);
        try {
            app(AgencyImport::class)->import($export);
            $this->fail('A damaged file was accepted.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('damaged (listings)', $e->getMessage());
        }
        $this->assertSame(0, Listing::acrossAgencies()->where('agency_id', $this->agency->id)->count());
    }

    public function test_changes_are_paused_while_moving_and_the_old_copy_is_marked_moved(): void
    {
        $this->artisan('soldly:cells:export-agency', ['agency' => $this->agency->id])->assertSuccessful();
        $listing = Listing::acrossAgencies()->where('agency_id', $this->agency->id)->firstOrFail();
        $this->assertNotSame(423, $this->actingAs($this->principal)->get(route('dashboard'))->status(), 'Looking is fine.');
        $this->actingAs($this->principal)->patch(route('agency.listings.update', $listing), ['headline' => 'x'])->assertStatus(423);

        $path = (string) collect(Storage::disk('local')->files('cell-moves'))->first();
        $this->artisan('soldly:cells:finish-move', ['agency' => $this->agency->id])->assertFailed(); // not imported yet
        DB::table('cell_agencies')->insert(['cell_id' => '2', 'agency_id' => $this->agency->id, 'name' => 'Harbour Realty', 'created_at' => now(), 'updated_at' => now()]);

        DB::table('listings')->where('id', $listing->id)->update(['headline' => 'Changed after the file was made']);
        $this->artisan('soldly:cells:finish-move', ['agency' => $this->agency->id, '--file' => $path])->assertFailed();
        DB::table('listings')->where('id', $listing->id)->update(['headline' => $listing->headline]);

        $this->artisan('soldly:cells:finish-move', ['agency' => $this->agency->id, '--file' => $path])->assertSuccessful();
        $this->assertSame(['moved', '2'], [$this->agency->fresh()?->cell_move_status, $this->agency->fresh()?->cell_moved_to]);
        $this->assertSame([], app(Directory::class)->cellsForEmail('pat@harbour.test'), 'Its people are the new cell\'s now.');

        $this->artisan('soldly:cells:directory-sync')->assertSuccessful();
        $this->assertNull(app(Directory::class)->cellForHost('harbour.stores.soldsolo.test'), 'The nightly repair leaves a moved agency alone.');
        $this->assertSame([], app(Directory::class)->cellsForEmail('pat@harbour.test'));
    }

    public function test_cancelling_lifts_the_pause(): void
    {
        $this->artisan('soldly:cells:export-agency', ['agency' => $this->agency->id])->assertSuccessful();
        $this->artisan('soldly:cells:export-agency', ['agency' => $this->agency->id, '--cancel' => true])->assertSuccessful();
        $this->assertNull($this->agency->fresh()?->cell_move_status);
    }

    public function test_a_new_cell_numbers_its_rows_in_its_own_range(): void
    {
        DB::statement('CREATE SEQUENCE cell_range_check_seq');
        $this->artisan('soldly:cells:id-range', ['--only' => 'cell_range_check_seq'])->expectsOutputToContain('home cell')->assertSuccessful();
        config(['cell.id' => '3']);
        $this->artisan('soldly:cells:id-range', ['--only' => 'cell_range_check_seq'])->assertSuccessful();
        $this->assertSame(3_000_000_000_000, (int) DB::selectOne("select nextval('cell_range_check_seq') as v")->v);
    }
}
