<?php

namespace Tests\Feature;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_data_matches_the_mockups(): void
    {
        $this->seed(DemoSeeder::class);

        $agency = Agency::query()->where('slug', 'northbank-property')->firstOrFail();
        $jess = User::query()->where('email', 'jess@northbank.soldly.test')->firstOrFail();

        $this->assertSame(AgencyRole::Principal, $jess->roleIn($agency));
        $this->assertSame(5, $agency->members()->count()); // Sprint 48.8: principal, admin, two agents, assistant
        $this->assertSame(5, Listing::acrossAgencies()->count());

        $elm = Listing::acrossAgencies()->where('reaxml_unique_id', 'demo-elm-court')->firstOrFail();
        $this->assertSame(ListingStatus::UnderOffer, $elm->status);
        $this->assertTrue($elm->isPrivateSale());
        $this->assertSame('7 Elm Court, Seaview QLD 4561', $elm->displayAddress());

        $rejected = ListingPortalState::query()->where('status', PortalListingStatus::Rejected->value)->firstOrFail();
        $this->assertSame('Floor plan is a PDF. Domain needs JPG or PNG.', $rejected->last_error);
        $this->assertSame(3, Enquiry::acrossAgencies()->count());
    }

    public function test_demo_seeder_is_safe_to_run_again(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class);

        $this->assertSame(5, Listing::acrossAgencies()->count());
        $this->assertSame(1, Agency::query()->count());
        $this->assertSame(3, Enquiry::acrossAgencies()->count());
    }

    public function test_demo_users_can_sign_in(): void
    {
        $this->seed(DemoSeeder::class);

        $this->post('/login', ['email' => 'jess@northbank.soldly.test', 'password' => 'password'])->assertRedirect('/dashboard');
    }

    public function test_main_seeder_adds_demo_data_only_when_switched_on(): void
    {
        config(['soldly.demo_data' => false]);
        $this->seed(DatabaseSeeder::class);
        $this->assertSame(0, Listing::acrossAgencies()->count());

        config(['soldly.demo_data' => true]);
        $this->seed(DatabaseSeeder::class);
        $this->assertSame(5, Listing::acrossAgencies()->count());
    }
}
