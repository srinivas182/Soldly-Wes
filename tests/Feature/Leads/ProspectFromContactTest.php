<?php

namespace Tests\Feature\Leads;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Contact\Contacts;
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

    /** Sprint 50.2: "+ Add" in a column adds straight into that stage, with its next step, and stays on the board. */
    public function test_quick_add_puts_the_prospect_in_the_column_it_was_added_to(): void
    {
        $agency = Agency::factory()->create();
        $sam = User::factory()->memberOf($agency, AgencyRole::Agent)->create();

        $this->actingAs($sam)->from('http://localhost/agent/pipeline')->post('http://localhost/agent/pipeline', ['name' => 'Lee Shaw', 'address' => '3 Bay Road', 'stage' => 'appraised'])
            ->assertRedirect('http://localhost/agent/pipeline')->assertSessionHas('status', 'Lee Shaw added to Appraised.');
        $deal = PipelineDeal::query()->sole();
        $this->assertSame(['appraised', 'Create and send the proposal', $sam->id], [$deal->stage, $deal->next_action, $deal->agent_id]);

        $this->actingAs($sam)->post('http://localhost/agent/pipeline', ['name' => 'X', 'address' => '1 Road', 'stage' => 'lost'])->assertSessionHasErrors('stage');
    }

    /** Sprint 54.4 (owner, 23 Dec 2026): pressing "Make a seller prospect" again opens the one made, and the contact becomes a seller. */
    public function test_a_second_make_a_seller_prospect_opens_the_first_and_the_contact_is_a_seller(): void
    {
        $agency = Agency::factory()->create();
        $sam = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $contact = Contact::query()->withoutGlobalScopes()->create(['agency_id' => $agency->id, 'name' => 'Srini Seller', 'email' => 'srini@seller.test', 'kind' => 'buyer', 'source' => 'enquiry']);

        $this->actingAs($sam)->post('http://localhost/agent/pipeline', ['name' => 'Srini Seller', 'address' => '4 Bay Road', 'contact_id' => $contact->id])->assertRedirect();
        $deal = PipelineDeal::query()->sole();
        $this->assertSame('vendor', $contact->fresh()?->kind);

        $this->actingAs($sam)->get("http://localhost/agent/pipeline?contact={$contact->id}")->assertRedirect("/agent/pipeline/{$deal->id}");
        $this->actingAs($sam)->post('http://localhost/agent/pipeline', ['name' => 'Srini Seller', 'address' => '4 Bay Road', 'contact_id' => $contact->id])
            ->assertRedirect("/agent/pipeline/{$deal->id}")->assertSessionHas('status', 'Srini Seller is already in the pipeline.');
        $this->assertSame(1, PipelineDeal::query()->count());
    }

    public function test_someone_who_books_an_appraisal_after_a_buyer_enquiry_becomes_a_seller(): void
    {
        $agency = Agency::factory()->create();
        $contacts = app(Contacts::class);
        $owner = ['agency_id' => $agency->id, 'owner_user_id' => null];
        $buyer = $contacts->match($owner, 'Srini', 'srini@seller.test', null);
        $this->assertSame('buyer', $buyer->kind);
        $this->assertSame('vendor', $contacts->match($owner, 'Srini', 'srini@seller.test', null, 'booking', 'vendor')->kind);
        $this->assertSame('vendor', $contacts->match($owner, 'Srini', 'srini@seller.test', null)->kind); // a later buyer message keeps them a seller
    }
}
