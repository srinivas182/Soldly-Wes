<?php

namespace Tests\Feature\Syndication;

use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Syndication\PortalStatus;
use App\Models\User;
use Database\Seeders\PortalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sprint 71.12 (client feedback, 31 Dec): a private seller never sees "Needs a fix" for something only HQ can do. */
class PrivatePortalWaitingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PortalSeeder::class);
    }

    /** @return array<string, mixed> */
    private function row(Listing $listing, string $key = 'rea'): array
    {
        $rows = collect(app(PortalStatus::class)->for($listing));

        return (array) ($rows->firstWhere('key', $key) ?? $rows->first() ?? []);
    }

    public function test_a_private_listing_waiting_on_hq_reads_being_set_up(): void
    {
        $house = Agency::factory()->create(['licence_verified_at' => null]);
        config(['syndication.house_agency_id' => (string) $house->id]);
        $seller = User::factory()->create();
        $listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $seller->id, 'status' => ListingStatus::Active]);
        ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => MediaType::Photo, 'path' => 'p.jpg', 'variant_paths' => ['large' => 'p-l.jpg'], 'position' => 1, 'is_hero' => true, 'checks' => []]);

        $row = $this->row($listing);
        $this->assertSame('on_hold', $row['status']);
        $this->assertSame('Being set up', $row['label']);
    }

    public function test_a_problem_the_seller_can_fix_still_needs_a_fix(): void
    {
        config(['syndication.house_agency_id' => null]);
        $listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => User::factory()->create()->id, 'status' => ListingStatus::Active, 'headline' => '']);

        $row = $this->row($listing);
        $this->assertSame('rejected', $row['status']);
        $this->assertSame('Needs a fix', $row['label']);
    }

    public function test_an_agency_listing_keeps_needs_a_fix(): void
    {
        $agency = Agency::factory()->create(['licence_verified_at' => null]);
        $listing = Listing::factory()->create(['agency_id' => $agency->id, 'status' => ListingStatus::Active]);
        $this->assertNotNull(Portal::query()->first());

        $this->assertSame('Needs a fix', $this->row($listing)['label']);
    }
}
