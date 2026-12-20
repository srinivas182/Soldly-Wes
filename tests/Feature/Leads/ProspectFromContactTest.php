<?php

namespace Tests\Feature\Leads;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Contact\Models\Contact;
use App\Domain\Leads\Models\PipelineDeal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 50.1: "Make a seller prospect" from a contact or conversation, filled in so nothing is retyped. */
class ProspectFromContactTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_contact_fills_in_the_new_prospect_and_is_linked_to_it(): void
    {
        config(['inertia.ssr.enabled' => false]);
        $agency = Agency::factory()->create();
        $sam = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $contact = Contact::query()->withoutGlobalScopes()->create(['agency_id' => $agency->id, 'name' => 'Kim Park', 'email' => 'kim@park.test', 'mobile' => '0412 555 222', 'address' => '12 Wren Street', 'kind' => 'vendor', 'source' => 'manual']);

        $this->actingAs($sam)->get("http://localhost/agent/pipeline?contact={$contact->id}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('pipeline/index')->where('prefill.contact_id', $contact->id)->where('prefill.name', 'Kim Park')->where('prefill.address', '12 Wren Street'));

        $this->actingAs($sam)->post('http://localhost/agent/pipeline', ['name' => 'Kim Park', 'address' => '12 Wren Street', 'email' => 'kim@park.test', 'contact_id' => $contact->id])->assertRedirect();
        $this->assertSame($contact->id, PipelineDeal::query()->sole()->contact_id);
    }

    public function test_someone_elses_private_contact_or_another_agencys_is_not_used(): void
    {
        config(['inertia.ssr.enabled' => false]);
        $agency = Agency::factory()->create();
        $sam = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $aisha = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $private = Contact::query()->withoutGlobalScopes()->create(['agency_id' => $agency->id, 'name' => 'Private', 'kind' => 'vendor', 'source' => 'manual', 'private' => true, 'owner_user_id' => $aisha->id]);
        $other = Contact::query()->withoutGlobalScopes()->create(['agency_id' => Agency::factory()->create()->id, 'name' => 'Other', 'kind' => 'vendor', 'source' => 'manual']);

        foreach ([$private, $other] as $c) {
            $this->actingAs($sam)->get("http://localhost/agent/pipeline?contact={$c->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('prefill', null));
        }
        $this->actingAs($sam)->post('http://localhost/agent/pipeline', ['name' => 'X', 'address' => '1 Road', 'contact_id' => $other->id])->assertRedirect();
        $this->assertNull(PipelineDeal::query()->sole()->contact_id);
    }
}
