<?php

namespace Tests\Feature\Cells;

use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Tenancy\AgencyLock;
use App\Domain\Shared\Tenancy\AgencyScope;
use App\Domain\Shared\Tenancy\CurrentAgency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** Sprint 49.2b: the database lock per agency. */
class AgencyLockTest extends TestCase
{
    use RefreshDatabase;

    private Agency $mine;

    private Agency $theirs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mine = Agency::factory()->create();
        $this->theirs = Agency::factory()->create();
        Listing::factory()->create(['agency_id' => $this->mine->id]);
        Listing::factory()->count(2)->create(['agency_id' => $this->theirs->id]);
    }

    /** Act as the app's own database role (not the tables' owner), as in production once switched on. */
    private function asAppRole(): void
    {
        DB::statement('CREATE ROLE soldly_lock_test NOLOGIN NOSUPERUSER NOBYPASSRLS');
        DB::statement('GRANT USAGE ON SCHEMA public TO soldly_lock_test');
        DB::statement('GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO soldly_lock_test');
        DB::statement('GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO soldly_lock_test');
        DB::statement('SET LOCAL ROLE soldly_lock_test');
    }

    private function lock(string $mode): AgencyLock
    {
        config(['cell.agency_lock' => $mode]);
        $lock = new AgencyLock;
        DB::connection()->beforeExecuting(fn (string $sql, array $b, $c) => $lock->beforeStatement($sql, $c));

        return $lock;
    }

    public function test_a_missed_filter_in_an_agencys_request_only_sees_that_agency(): void
    {
        $this->asAppRole();
        $this->lock('on');

        $this->assertSame(3, DB::table('listings')->count(), 'No agency: everything (queues, console, platform staff).');

        app(CurrentAgency::class)->set($this->mine);
        $this->assertSame(1, DB::table('listings')->count(), 'A plain query with no agency filter is limited.');
        $this->assertSame(1, Listing::query()->count());
        $this->assertSame(3, Listing::acrossAgencies()->count(), 'Deliberately across agencies: allowed.');
        $this->assertSame(3, Listing::query()->withoutGlobalScopes()->count());
        $this->assertSame(3, AgencyScope::markAcross(DB::table('listings'))->count());
        $this->assertSame(0, DB::table('listings')->where('agency_id', $this->theirs->id)->update(['updated_at' => now()]), 'Another agency\'s rows cannot be changed.');

        app(CurrentAgency::class)->clear();
        $this->assertSame(3, DB::table('listings')->count());
    }

    public function test_writing_a_row_for_another_agency_is_refused(): void
    {
        $this->asAppRole();
        $this->lock('on');
        app(CurrentAgency::class)->set($this->mine);
        $listing = Listing::query()->firstOrFail();

        $this->expectExceptionMessage('row-level security');
        DB::table('listings')->where('id', $listing->id)->update(['agency_id' => $this->theirs->id]);
    }

    public function test_observe_mode_logs_what_it_would_limit_and_limits_nothing(): void
    {
        $this->asAppRole();
        Log::shouldReceive('channel')->once()->andReturnSelf();
        Log::shouldReceive('warning')->once()->with('agency_lock.would_limit', \Mockery::on(fn ($c) => str_contains($c['sql'], 'listings') && $c['agency_id'] === $this->mine->id));
        $this->lock('observe');
        app(CurrentAgency::class)->set($this->mine);

        $this->assertSame(3, DB::table('listings')->count());
        DB::table('listings')->count(); // logged once only
        Listing::query()->count(); // scoped: fine
        Listing::acrossAgencies()->count(); // marked: fine
        DB::table('listings')->where('agency_id', $this->mine->id)->count(); // filters itself: fine

    }

    public function test_off_by_default_and_the_owner_is_never_limited(): void
    {
        $this->assertSame('off', app(AgencyLock::class)->mode());
        $this->lock('on');
        app(CurrentAgency::class)->set($this->mine);
        $this->assertSame(3, DB::table('listings')->count(), 'The tables\' owner (today\'s production user) is not limited.');
    }

    public function test_it_recognises_statements_on_agency_tables(): void
    {
        $this->assertTrue(AgencyLock::touchesAgencyTable('select * from "listings" where "id" = ?'));
        $this->assertTrue(AgencyLock::touchesAgencyTable('select * from "contacts" inner join "enquiries" on 1=1'));
        $this->assertTrue(AgencyLock::touchesAgencyTable('update "offices" set "name" = ?'));
        $this->assertFalse(AgencyLock::touchesAgencyTable('select * from "listing_media"'));
        $this->assertFalse(AgencyLock::touchesAgencyTable('select * from "users"'));
    }
}
