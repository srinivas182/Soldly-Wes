<?php

namespace Tests\Feature\Platform;

use App\Domain\Ai\Bot\Models\DemoBooking;
use App\Domain\Marketing\Enums\EnquiryStatus;
use App\Domain\Marketing\Models\PartnerEnquiry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AdminEnquiriesTest extends TestCase
{
    use RefreshDatabase;

    private function enquiry(string $type, string $status = 'new'): PartnerEnquiry
    {
        return PartnerEnquiry::query()->create([
            'type' => $type,
            'status' => $status,
            'name' => 'Person '.uniqid(),
            'email' => uniqid().'@example.test',
            'agency_name' => $type === 'partner' ? 'Agency' : null,
            'message' => 'Hello',
        ]);
    }

    public function test_only_platform_staff_can_see_enquiries(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/enquiries')->assertForbidden();
    }

    public function test_admin_can_list_and_filter_enquiries(): void
    {
        $this->enquiry('partner');
        $this->enquiry('partner', 'contacted');
        $this->enquiry('general');
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();

        $this->actingAs($admin)->get('/admin/enquiries')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/enquiries')
            ->has('enquiries.data', 3)
            ->where('counts.new', 2));

        $this->actingAs($admin)->get('/admin/enquiries?type=partner')->assertInertia(fn (AssertableInertia $page) => $page->has('enquiries.data', 2));
        $this->actingAs($admin)->get('/admin/enquiries?status=contacted')->assertInertia(fn (AssertableInertia $page) => $page->has('enquiries.data', 1));
        $this->actingAs($admin)->get('/admin')->assertInertia(fn (AssertableInertia $page) => $page->where('stats.new_enquiries', 2));
    }

    public function test_admin_can_update_the_status(): void
    {
        $enquiry = $this->enquiry('partner');
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();

        $this->actingAs($admin)->patch("/admin/enquiries/{$enquiry->id}", ['status' => 'converted'])->assertSessionHas('status', 'enquiry-updated');
        $this->assertSame(EnquiryStatus::Converted, $enquiry->refresh()->status);

        $this->actingAs($admin)->patch("/admin/enquiries/{$enquiry->id}", ['status' => 'lost'])->assertSessionHasErrors('status');
    }

    /** Sprint 54.1 (QA, 22 Dec 2026): everything sent, including the demo they booked, shows in the details. */
    public function test_the_details_include_the_message_and_the_demo_they_booked(): void
    {
        $e = $this->enquiry('partner');
        DemoBooking::query()->create(['partner_enquiry_id' => $e->id, 'name' => $e->name, 'email' => $e->email, 'starts_at' => Carbon::parse('2027-01-07 10:00', 'Australia/Sydney')->utc(),
            'ends_at' => Carbon::parse('2027-01-07 10:20', 'Australia/Sydney')->utc(), 'token' => str_repeat('a', 40)]);
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();

        $this->actingAs($admin)->get('/admin/enquiries')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('enquiries.data.0.message', 'Hello')->where('enquiries.data.0.agency_name', 'Agency')->where('enquiries.data.0.demo_at', 'Thu 7 Jan 2027, 10:00am'));
    }
}
