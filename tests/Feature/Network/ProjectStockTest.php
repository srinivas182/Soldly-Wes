<?php

namespace Tests\Feature\Network;

use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Network\Models\Earning;
use App\Domain\Network\Models\NetworkMember;
use App\Domain\Network\Notifications\NetworkNotice;
use App\Domain\Network\Projects\Models\DeveloperAccess;
use App\Domain\Network\Projects\Models\Lot;
use App\Domain\Network\Projects\Models\Project;
use App\Domain\Network\Projects\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 18.4: shared project stock, holds, reservations and the developer's login. */
class ProjectStockTest extends TestCase
{
    use MakesNetworks, RefreshDatabase;

    private const APP = 'http://localhost';

    private const SITE = 'http://harbour.stores.soldly.test';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
        $this->makeNetwork();
    }

    private function project(): Project
    {
        $this->actingAs($this->principal)->post(self::APP.'/agency/projects', ['name' => 'Harbour Rise', 'developer_name' => 'Rise Developments', 'kind' => 'apartments',
            'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095'])->assertRedirect();
        $project = Project::query()->sole();
        $this->actingAs($this->principal)->post(self::APP."/agency/projects/{$project->id}/lots", ['csv' => "Lot,Stage,Bedrooms,Bathrooms,Car spaces,Internal m2,Price\n101,Stage 1,2,2,1,85,\"$950,000\"\n102,Stage 1,1,1,0,55,690000\n103,Stage 2,3,2,2,120,1450000\n,,,,,,\n104,,,,,,12"])
            ->assertSessionHas('status', fn (string $s) => str_contains($s, 'Lots added: 3.') && str_contains($s, 'Row 6'));
        $this->actingAs($this->principal)->put(self::APP."/agency/projects/{$project->id}", ['name' => 'Harbour Rise', 'kind' => 'apartments', 'suburb_name' => 'Manly', 'state' => 'NSW',
            'status' => 'selling', 'commission_type' => 'percent', 'commission_value' => 3, 'hold_hours' => 24, 'max_holds_per_agent' => 1, 'sell_scope' => 'network', 'paid_on_exchange_percent' => 50])
            ->assertSessionHasNoErrors();

        return $project->refresh();
    }

    public function test_agents_hold_and_reserve_lots_without_double_booking(): void
    {
        $project = $this->project();
        $jane = $this->activeAgent('Jane Smith');
        $tom = $this->activeAgent('Tom Agent');
        $lot = Lot::query()->where('lot_number', '101')->sole();
        $this->assertSame([95000000, 'Stage 1', 85], [$lot->price_cents, $lot->stage?->name, $lot->internal_m2]);

        $this->actingAs($jane)->get(self::APP.'/agent/projects')->assertInertia(fn (AssertableInertia $page) => $page->where('projects.0.available', 3));
        $this->actingAs($jane)->post(self::APP."/agent/projects/{$project->id}/lots/{$lot->id}/hold")->assertSessionHasNoErrors();
        $this->actingAs($tom)->post(self::APP."/agent/projects/{$project->id}/lots/{$lot->id}/hold")->assertSessionHasErrors('lot'); // already held
        $this->actingAs($tom)->post(self::APP."/agent/projects/{$project->id}/lots/{$lot->id}/reserve", ['buyer_name' => 'B', 'buyer_email' => 'b@example.test'])->assertSessionHasErrors('lot');
        $other = Lot::query()->where('lot_number', '102')->sole();
        $this->actingAs($jane)->post(self::APP."/agent/projects/{$project->id}/lots/{$other->id}/hold")->assertSessionHasErrors('lot'); // one hold at a time here

        $this->actingAs($tom)->get(self::APP."/agent/projects/{$project->id}")->assertInertia(fn (AssertableInertia $page) => $page->component('areas/agent/project')
            ->where('lots.0.status', 'held')->where('lots.0.mine', false)->where('lots.0.held_by', null)); // agents don't see who

        // Holds run out.
        $this->travel(25)->hours();
        $this->artisan('soldly:projects:holds')->expectsOutputToContain('Holds released: 1.');
        $this->travelBack();
        $this->assertSame('available', $lot->refresh()->status);

        $this->actingAs($jane)->post(self::APP."/agent/projects/{$project->id}/lots/{$lot->id}/reserve", ['buyer_name' => 'Ann Buyer', 'buyer_email' => 'Ann@Example.test',
            'buyer_solicitor' => 'Smith Legal', 'foreign_buyer' => true])->assertSessionHasNoErrors();
        $reservation = Reservation::query()->sole();
        $this->assertSame(['requested', 'reserved', 2850000, 'ann@example.test'], [$reservation->status, $lot->refresh()->status, $reservation->commission_cents, $reservation->buyer_email]);
        Notification::assertSentTo($this->principal, NetworkNotice::class, fn (NetworkNotice $n) => $n->kind === 'reservation' && str_contains($n->lines[0], 'foreign buyer'));

        // Draft or closed projects, and paused agents, can't be sold.
        NetworkMember::query()->where('user_id', $tom->id)->update(['status' => 'paused']);
        $this->actingAs($tom)->get(self::APP."/agent/projects/{$project->id}")->assertNotFound();
        $this->actingAs($this->principal)->get(self::APP."/agent/projects/{$project->id}")->assertNotFound(); // not a network member
    }

    public function test_the_developer_accepts_and_exchange_and_settlement_flow_to_the_pipeline(): void
    {
        $project = $this->project();
        $jane = $this->activeAgent('Jane Smith');
        $lot = Lot::query()->where('lot_number', '103')->sole();

        $this->actingAs($this->principal)->post(self::APP."/agency/projects/{$project->id}/developer", ['email' => 'Dev@Rise.test'])->assertSessionHasNoErrors();
        $token = '';
        Notification::assertSentOnDemand(NetworkNotice::class, function (NetworkNotice $n) use (&$token) {
            $token = substr((string) $n->url, strrpos((string) $n->url, '/') + 1);

            return $n->kind === 'developer_invited';
        });
        auth()->logout();
        $this->get(self::APP."/project-partner/join/{$token}")->assertInertia(fn (AssertableInertia $page) => $page->component('project-partner/join')->where('has_account', false));
        $this->post(self::APP."/project-partner/join/{$token}/register", ['name' => 'Dev Eloper', 'password' => 'a-long-password-1', 'password_confirmation' => 'a-long-password-1'])
            ->assertRedirect("/project-partner/{$project->id}");
        $developer = User::query()->where('email', 'dev@rise.test')->sole();
        $this->assertNotNull(DeveloperAccess::query()->sole()->accepted_at);

        $this->actingAs($jane)->post(self::APP."/agent/projects/{$project->id}/lots/{$lot->id}/reserve", ['buyer_name' => 'Ann Buyer', 'buyer_email' => 'ann@example.test'])->assertSessionHasNoErrors();
        Notification::assertSentTo($developer, NetworkNotice::class, fn (NetworkNotice $n) => $n->kind === 'reservation');
        $reservation = Reservation::query()->sole();

        $this->actingAs($developer)->get(self::APP."/project-partner/{$project->id}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('project-partner/show')
            ->where('progress.by_status.reserved', 1)->where('reservations.0.agent', 'Jane Smith'));
        $this->actingAs($developer)->get(self::APP.'/agency/network')->assertStatus(403); // nothing else
        $this->actingAs(User::factory()->create())->get(self::APP."/project-partner/{$project->id}")->assertNotFound();

        $base = self::APP."/project-partner/{$project->id}/reservations/{$reservation->id}";
        $this->actingAs($developer)->post("{$base}/exchange")->assertStatus(422); // accept first
        $this->actingAs($developer)->post("{$base}/accept")->assertSessionHasNoErrors();
        Notification::assertSentTo($jane, NetworkNotice::class, fn (NetworkNotice $n) => $n->kind === 'reservation_decided');
        $this->actingAs($developer)->post("{$base}/exchange")->assertSessionHasNoErrors();
        $deal = PipelineDeal::query()->findOrFail($reservation->refresh()->deal_id);
        $this->assertSame([$jane->id, 'sold', 1450000, '3.00', 'project'], [$deal->agent_id, $deal->stage, $deal->expected_price, $deal->commission_percent, $deal->source]);
        $this->assertSame('exchanged', $lot->refresh()->status);

        // Settlement flows through the pipeline, so revenue share follows (Sprint 18.3).
        $this->network->forceFill(['recruitment_enabled' => true, 'recruitment_levels' => [10], 'legal_review_confirmed_at' => now(), 'network_share_percent' => 20])->save();
        $sponsor = $this->activeAgent('Sue Sponsor');
        NetworkMember::query()->where('user_id', $jane->id)->update(['sponsor_member_id' => NetworkMember::query()->where('user_id', $sponsor->id)->value('id')]);
        $this->actingAs($this->principal)->post(self::APP."/agency/projects/{$project->id}/reservations/{$reservation->id}/settle")->assertSessionHasNoErrors();
        $this->assertSame(['settled', 'settled', 'settled'], [$reservation->refresh()->status, $lot->refresh()->status, $deal->refresh()->stage]);
        $this->assertSame(87000, (int) Earning::query()->where('payee_name', 'Sue Sponsor')->value('amount_cents')); // 10% of the network's 20% of $43,500
    }

    public function test_a_declined_reservation_frees_the_lot_and_the_public_page_shows_what_is_available(): void
    {
        $project = $this->project();
        $jane = $this->activeAgent('Jane Smith');
        $lot = Lot::query()->where('lot_number', '102')->sole();
        $this->actingAs($jane)->post(self::APP."/agent/projects/{$project->id}/lots/{$lot->id}/reserve", ['buyer_name' => 'Ann', 'buyer_email' => 'ann@example.test'])->assertSessionHasNoErrors();
        $reservation = Reservation::query()->sole();
        $this->actingAs($this->principal)->post(self::APP."/agency/projects/{$project->id}/reservations/{$reservation->id}/decline", ['reason' => 'Price changed'])->assertSessionHasNoErrors();
        $this->assertSame(['declined', 'available'], [$reservation->refresh()->status, $lot->refresh()->status]);

        $this->actingAs($this->principal)->put(self::APP."/agency/projects/{$project->id}/lots/{$lot->id}", ['action' => 'withdraw', 'price' => 700000])->assertSessionHasNoErrors();
        $this->assertSame(['withdrawn', 70000000], [$lot->refresh()->status, $lot->price_cents]);
        $this->actingAs($this->principal)->post(self::APP."/agency/projects/{$project->id}/documents", ['title' => 'Floor plans', 'file' => UploadedFile::fake()->create('plans.pdf', 200, 'application/pdf')])
            ->assertSessionHasNoErrors();
        $doc = $project->documents()->sole();
        $this->actingAs($jane)->get(self::APP.'/project-documents/'.$doc->id)->assertOk();
        $this->actingAs(User::factory()->create())->get(self::APP.'/project-documents/'.$doc->id)->assertNotFound();

        auth()->logout();
        $this->get(self::SITE.'/projects/harbour-rise')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('storefront/project')->has('lots', 2));
        $this->post(self::SITE.'/projects/harbour-rise/enquire', ['name' => 'Kim', 'email' => 'kim@example.test', 'message' => 'Is 101 still free?'])->assertSessionHas('status');
        $project->update(['status' => 'draft']);
        $this->get(self::SITE.'/projects/harbour-rise')->assertNotFound();
    }
}
