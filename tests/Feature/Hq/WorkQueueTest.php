<?php

namespace Tests\Feature\Hq;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Marketing\Enums\EnquiryStatus;
use App\Domain\Marketing\Enums\EnquiryType;
use App\Domain\Marketing\Models\PartnerEnquiry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 59.2: one queue of everything waiting for HQ, with who looks after each item. */
class WorkQueueTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_queue_lists_waiting_work_most_urgent_first_with_what_to_do(): void
    {
        $this->travelTo(now()->subDays(3));
        $old = Agency::factory()->create(['name' => 'Harbour Homes', 'licence_number' => 'NSW-12345', 'licence_state' => 'NSW', 'licence_verified_at' => null]);
        $this->travelBack();
        PartnerEnquiry::query()->create(['type' => EnquiryType::General, 'status' => EnquiryStatus::New, 'name' => 'Ana', 'email' => 'ana@example.com', 'agency_name' => 'Coastline Realty']);
        Agency::factory()->create(['name' => 'Done Realty', 'licence_verified_at' => now()]);
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();

        $this->actingAs($admin)->get('http://localhost/admin/queue')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('admin/queue')
                ->has('items', 2)
                ->where('items.0.key', 'agency-licence-'.$old->id)
                ->where('items.0.state', 'overdue')
                ->where('items.0.action.url', '/admin/agencies/'.$old->id.'/licence')
                ->where('items.1.title', 'Enquiry: Coastline Realty')
                ->where('items.1.group', 'enquiries'));
    }

    public function test_items_can_be_given_to_hq_staff_only(): void
    {
        $agency = Agency::factory()->create(['licence_verified_at' => null]);
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $key = 'agency-licence-'.$agency->id;

        $this->actingAs($admin)->post('http://localhost/admin/queue/assign', ['key' => $key, 'user_id' => $admin->id])->assertRedirect();
        $this->assertSame($admin->id, (int) DB::table('hq_queue_assignments')->where('item_key', $key)->value('user_id'));
        $this->actingAs($admin)->get('http://localhost/admin/queue')->assertInertia(fn (AssertableInertia $page) => $page->where('items.0.assignee.id', $admin->id));

        $agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $this->actingAs($admin)->post('http://localhost/admin/queue/assign', ['key' => $key, 'user_id' => $agent->id])->assertStatus(422);
        $this->actingAs($agent)->post('http://localhost/admin/queue/assign', ['key' => $key, 'user_id' => null])->assertForbidden();

        $this->actingAs($admin)->post('http://localhost/admin/queue/assign', ['key' => $key, 'user_id' => null])->assertRedirect();
        $this->assertSame(0, DB::table('hq_queue_assignments')->count());
    }
}
