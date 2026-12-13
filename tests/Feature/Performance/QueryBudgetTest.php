<?php

namespace Tests\Feature\Performance;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Sprint 22.2: the busiest public pages stay within a database query budget, with the demo data
 * plus 60 more live listings, so a change that adds a query per listing or per currency fails here.
 */
class QueryBudgetTest extends TestCase
{
    use RefreshDatabase;

    private int $queries = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.demo_data' => true, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.platform' => 'localhost']);
        $this->seed(DatabaseSeeder::class);
        Listing::factory()->count(60)->create(['agency_id' => null, 'status' => ListingStatus::Active->value, 'listed_at' => now()]);
        DB::listen(function (): void {
            $this->queries++;
        });
    }

    private function queriesFor(string $url): int
    {
        $this->get($url); // warm caches, as a busy site would be
        $this->queries = 0;
        $this->get($url)->assertOk();

        return $this->queries;
    }

    public function test_public_pages_stay_within_their_query_budget(): void
    {
        $listing = Listing::acrossAgencies()->whereNull('agency_id')->where('status', 'active')->firstOrFail();
        $budgets = [
            'http://localhost/' => 15,
            'http://localhost/help' => 10,
            // The main site (Sprint 29.10).
            'http://localhost/buy' => 15,
            'http://localhost/rent' => 15,
            'http://localhost/agents' => 20,
            'http://localhost/agents?place=Northbank' => 25,
            'http://localhost/sell' => 10,
            'http://localhost/pricing' => 10,
            'http://localhost/for-agents' => 15,
            'http://homes.soldly.test/' => 25,
            'http://homes.soldly.test/properties' => 15,
            'http://homes.soldly.test'.app(PublicListings::class)->path($listing) => 25,
            'http://homes.soldly.test/estimate' => 12,
        ];

        $over = [];
        foreach ($budgets as $url => $budget) {
            $n = $this->queriesFor($url);
            if ($n > $budget) {
                $over[] = "{$url}: {$n} queries (budget {$budget})";
            }
        }

        $this->assertSame([], $over);
    }
}
