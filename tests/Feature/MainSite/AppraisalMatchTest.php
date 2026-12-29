<?php

namespace Tests\Feature\MainSite;

use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Leads\AssistedLeadFees;
use App\Domain\Leads\Models\AgentSetting;
use App\Domain\Leads\Models\AppraisalMatch;
use App\Domain\Leads\Models\AppraisalMatchAgent;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Notifications\AppraisalMatchAccepted;
use App\Domain\Leads\Notifications\AppraisalMatchNobodyYet;
use App\Domain\Leads\Notifications\AppraisalMatchOffered;
use App\Domain\Shared\Consent\Consent;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 29.5: "match me with agents", the first three to accept get the owner's details. */
class AppraisalMatchTest extends TestCase
{
    use RefreshDatabase;

    private const MAIN = 'http://localhost';

    private Suburb $manly;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.platform' => 'localhost']);
        Notification::fake();
        app(Settings::class)->set(AssistedLeadFees::SETTING, 0); // free leads, shared by three; paid leads: AssistedLeadFeesTest (Sprint 70.1)
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->manly = Suburb::query()->create(['name' => 'Manly', 'postcode' => '2095', 'state' => 'NSW']);
        Suburb::query()->create(['name' => 'Bondi', 'postcode' => '2026', 'state' => 'NSW']);
    }

    /** An agent at their own agency whose territory includes the suburb. */
    private function agent(string $name, ?Suburb $covers = null): User
    {
        $agency = Agency::factory()->create(['name' => "{$name} Realty", 'status' => AgencyStatus::Active]);
        Storefront::query()->create(['agency_id' => $agency->id, 'name' => "{$name} Realty", 'slug' => str($name)->slug()->toString()]);
        $user = User::factory()->create(['name' => $name]);
        $agency->memberships()->create(['user_id' => $user->id, 'role' => 'agent', 'status' => 'active', 'joined_at' => now()]);
        AgentProfile::query()->withoutGlobalScopes()->create(['agency_id' => $agency->id, 'user_id' => $user->id, 'slug' => str($name)->slug().'-'.$user->id, 'show_on_storefront' => true]);
        if ($covers !== null) {
            AgentSetting::query()->create(['agency_id' => $agency->id, 'user_id' => $user->id, 'working' => true])->suburbs()->attach($covers->id);
        }

        return $user;
    }

    /** @return array<string, string> */
    private function request(string $suburb = 'Manly NSW 2095'): array
    {
        return ['name' => 'Kate Wilson', 'email' => 'kate@example.com', 'phone' => '0412 345 678', 'address' => '7 Elm Court', 'suburb' => $suburb,
            'property_type' => 'house', 'timing' => 'now', 'consent' => '1'];
    }

    public function test_nobody_picked_offers_the_request_to_every_agent_who_covers_the_suburb(): void
    {
        $agents = collect(['Sam', 'Aisha', 'Ben', 'Tom'])->map(fn ($n) => $this->agent($n, $this->manly));
        $elsewhere = $this->agent('Far');

        $this->post(self::MAIN.'/appraisal', $this->request())->assertRedirect('/appraisal/sent');

        $match = AppraisalMatch::query()->sole();
        $this->assertSame('open', $match->status);
        $this->assertEqualsCanonicalizing($agents->pluck('id')->all(), $match->agents()->pluck('user_id')->all());
        Notification::assertSentTo($agents->all(), AppraisalMatchOffered::class);
        Notification::assertNotSentTo($elsewhere, AppraisalMatchOffered::class);
        $this->assertSame(0, PipelineDeal::query()->count()); // nobody has the owner's details yet
        $this->assertSame(1, Consent::query()->where('purpose', 'main_appraisal_match')->count());

        $this->followingRedirects()->get(self::MAIN.'/appraisal/sent')->assertOk();
        // Before accepting, an agent sees the suburb, type and timing, never the owner.
        $this->actingAs($agents[0])->get(self::MAIN.'/agent/appraisal-requests')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agent/appraisal-requests')
            ->where('requests.0.status', 'open')
            ->where('requests.0.suburb', 'Manly NSW 2095')
            ->where('requests.0.timing', 'As soon as possible')
            ->where('requests.0.places_left', 3)
            ->where('requests.0.owner', null));
    }

    public function test_the_first_three_to_accept_get_the_owner_and_the_fourth_is_too_late(): void
    {
        $agents = collect(['Sam', 'Aisha', 'Ben', 'Tom'])->map(fn ($n) => $this->agent($n, $this->manly));
        $this->post(self::MAIN.'/appraisal', $this->request());
        $offer = fn (User $u) => AppraisalMatchAgent::query()->where('user_id', $u->id)->sole();

        foreach ([0, 1, 2] as $i) {
            $this->actingAs($agents[$i])->post(self::MAIN."/agent/appraisal-requests/{$offer($agents[$i])->id}/accept")->assertSessionHas('status', 'appraisal-accepted');
        }
        $this->actingAs($agents[3])->post(self::MAIN."/agent/appraisal-requests/{$offer($agents[3])->id}/accept")->assertSessionHas('status', 'appraisal-taken');

        $match = AppraisalMatch::query()->sole();
        $this->assertSame('filled', $match->status);
        $this->assertSame(3, $match->accepted_count);
        $deals = PipelineDeal::query()->get();
        $this->assertCount(3, $deals);
        $this->assertEqualsCanonicalizing($agents->take(3)->pluck('id')->all(), $deals->pluck('agent_id')->all());
        $this->assertSame('kate@example.com', $deals->first()?->email);
        $this->assertSame('taken', $offer($agents[3])->status);
        Notification::assertSentOnDemandTimes(AppraisalMatchAccepted::class, 3);

        // Accepting again does nothing new.
        $this->actingAs($agents[0])->post(self::MAIN."/agent/appraisal-requests/{$offer($agents[0])->id}/accept")->assertSessionHas('status', 'appraisal-accepted');
        $this->assertCount(3, PipelineDeal::query()->get());

        $this->actingAs($agents[0])->get(self::MAIN.'/agent/appraisal-requests')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('requests.0.status', 'accepted')
            ->where('requests.0.owner.name', 'Kate Wilson')
            ->where('requests.0.owner.phone', '0412 345 678'));
        $this->actingAs($agents[3])->get(self::MAIN.'/agent/appraisal-requests')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('requests.0.status', 'taken')->where('requests.0.owner', null));
    }

    public function test_an_agent_cannot_answer_someone_elses_place_and_can_decline_their_own(): void
    {
        $sam = $this->agent('Sam', $this->manly);
        $aisha = $this->agent('Aisha', $this->manly);
        $this->post(self::MAIN.'/appraisal', $this->request());
        $samsOffer = AppraisalMatchAgent::query()->where('user_id', $sam->id)->sole();

        $this->actingAs($aisha)->post(self::MAIN."/agent/appraisal-requests/{$samsOffer->id}/accept")->assertForbidden();
        $this->actingAs($sam)->post(self::MAIN."/agent/appraisal-requests/{$samsOffer->id}/decline")->assertSessionHas('status', 'appraisal-declined');
        $this->assertSame('declined', $samsOffer->refresh()->status);
        $this->assertSame(0, PipelineDeal::query()->count());
    }

    public function test_the_owner_hears_if_nobody_covers_the_suburb_or_it_was_not_picked(): void
    {
        $this->agent('Sam', $this->manly);

        $this->post(self::MAIN.'/appraisal', $this->request('Bondi NSW 2026'))->assertSessionHasErrors('suburb');
        $this->post(self::MAIN.'/appraisal', $this->request('Atlantis'))->assertSessionHasErrors('suburb');
        $this->assertSame(0, AppraisalMatch::query()->count());
    }

    public function test_the_owner_is_told_once_if_nobody_accepts_and_old_requests_close(): void
    {
        $sam = $this->agent('Sam', $this->manly);
        $this->post(self::MAIN.'/appraisal', $this->request());
        $match = AppraisalMatch::query()->sole();

        $this->artisan('soldly:appraisal-matches:tick')->assertSuccessful();
        Notification::assertNothingSentTo(Notification::route('mail', 'kate@example.com'));

        $this->travelTo($match->due_at->copy()->addMinute());
        $this->artisan('soldly:appraisal-matches:tick')->expectsOutputToContain('Owners told: 1')->assertSuccessful();
        $this->artisan('soldly:appraisal-matches:tick')->expectsOutputToContain('Owners told: 0')->assertSuccessful();
        Notification::assertSentOnDemandTimes(AppraisalMatchNobodyYet::class, 1);

        $this->travelTo($match->closes_at->copy()->addMinute());
        $this->artisan('soldly:appraisal-matches:tick')->expectsOutputToContain('Requests closed: 1')->assertSuccessful();
        $this->assertSame('closed', $match->refresh()->status);
        $this->actingAs($sam)->post(self::MAIN.'/agent/appraisal-requests/'.AppraisalMatchAgent::query()->sole()->id.'/accept')->assertSessionHas('status', 'appraisal-taken');
    }

    public function test_appraisal_requests_are_in_the_agent_menu(): void
    {
        $sam = $this->agent('Sam');
        $this->actingAs($sam)->get(self::MAIN.'/agent/appraisal-requests')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('requests', 0)->where('places', 3));
    }
}
