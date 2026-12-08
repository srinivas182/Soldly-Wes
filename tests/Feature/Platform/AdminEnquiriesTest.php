<?php

namespace Tests\Feature\Platform;

use App\Domain\Marketing\Enums\EnquiryStatus;
use App\Domain\Marketing\Models\PartnerEnquiry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
