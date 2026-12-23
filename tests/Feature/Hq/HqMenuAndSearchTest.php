<?php

namespace Tests\Feature\Hq;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Marketing\Enums\EnquiryStatus;
use App\Domain\Marketing\Enums\EnquiryType;
use App\Domain\Marketing\Models\PartnerEnquiry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 59.1: HQ's menu counts and "Find anything". */
class HqMenuAndSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_hq_menu_counts_what_is_waiting(): void
    {
        Agency::factory()->create(['name' => 'Harbour Homes', 'licence_verified_at' => null]);
        PartnerEnquiry::query()->create(['type' => EnquiryType::cases()[0], 'status' => EnquiryStatus::New, 'name' => 'Ana', 'email' => 'ana@example.com']);
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();

        $this->actingAs($admin)->get('http://localhost/admin')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('menuCounts.licences', 1)->where('menuCounts.enquiries', 1)->where('menuCounts.queue', 2));
    }

    public function test_find_anything_finds_agencies_people_and_nothing_for_others(): void
    {
        $agency = Agency::factory()->create(['name' => 'Harbour Homes', 'licence_number' => 'NSW-12345']);
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create(['name' => 'Priya Shah', 'email' => 'priya@harbour.example']);
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();

        $groups = $this->actingAs($admin)->getJson('http://localhost/admin/search?q=nsw-123')->assertOk()->json('groups');
        $this->assertSame('Agencies', $groups[0]['group']);
        $this->assertSame('Harbour Homes', $groups[0]['items'][0]['label']);
        $this->assertSame('/admin/agencies?agency='.$agency->id, $groups[0]['items'][0]['href']);

        $people = collect($this->actingAs($admin)->getJson('http://localhost/admin/search?q=priya')->json('groups'))->firstWhere('group', 'People');
        $this->assertSame('Priya Shah', $people['items'][0]['label']);

        $this->actingAs($principal)->getJson('http://localhost/admin/search?q=priya')->assertForbidden();
    }
}
