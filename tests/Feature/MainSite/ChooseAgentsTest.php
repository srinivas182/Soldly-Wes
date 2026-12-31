<?php

declare(strict_types=1);

namespace Tests\Feature\MainSite;

use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Leads\AppraisalMatches;
use App\Domain\Leads\AssistedLeadFees;
use App\Domain\Leads\Models\AgentSetting;
use App\Domain\Leads\Models\AppraisalMatch;
use App\Domain\Leads\Models\AppraisalMatchAgent;
use App\Domain\Leads\Notifications\AppraisalMatchChooseMore;
use App\Domain\Leads\Notifications\AppraisalMatchNobodyYet;
use App\Domain\Leads\Notifications\AppraisalMatchOffered;
use App\Domain\Leads\Notifications\AppraisalMatchTaken;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 71.6 (Wes's minutes, point 8): the owner chooses which local agents get their request. */
class ChooseAgentsTest extends TestCase
{
    use RefreshDatabase;

    private const MAIN = 'http://localhost';

    private Suburb $manly;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.platform' => 'localhost']);
        Notification::fake();
        app(Settings::class)->set(AssistedLeadFees::SETTING, 0);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->manly = Suburb::query()->create(['name' => 'Manly', 'postcode' => '2095', 'state' => 'NSW']);
    }

    private function agent(string $name): AgentProfile
    {
        $agency = Agency::factory()->create(['name' => "{$name} Realty", 'status' => AgencyStatus::Active]);
        Storefront::query()->create(['agency_id' => $agency->id, 'name' => "{$name} Realty", 'slug' => str($name)->slug()->toString()]);
        $user = User::factory()->create(['name' => $name]);
        $agency->memberships()->create(['user_id' => $user->id, 'role' => 'agent', 'status' => 'active', 'joined_at' => now()]);
        $profile = AgentProfile::query()->withoutGlobalScopes()->create(['agency_id' => $agency->id, 'user_id' => $user->id, 'slug' => str($name)->slug().'-'.$user->id, 'show_on_storefront' => true]);
        AgentSetting::query()->create(['agency_id' => $agency->id, 'user_id' => $user->id, 'working' => true])->suburbs()->attach($this->manly->id);

        return $profile;
    }

    /** @return array<string, mixed> */
    private function request(array $chosen): array
    {
        return ['name' => 'Kate Wilson', 'email' => 'kate@example.com', 'address' => '7 Elm Court', 'suburb' => 'Manly NSW 2095', 'consent' => '1', 'match_agents' => $chosen];
    }

    public function test_the_owner_sees_the_agents_who_cover_the_suburb_and_only_the_chosen_ones_are_asked(): void
    {
        $profiles = collect(['Sam', 'Aisha', 'Ben', 'Tom'])->map(fn ($n) => $this->agent($n));

        $this->getJson(self::MAIN.'/appraisal/agents?suburb='.rawurlencode('Manly NSW 2095'))->assertOk()
            ->assertJsonPath('suburb', $this->manly->label())->assertJsonPath('max', 3)->assertJsonCount(4, 'agents');
        $this->get(self::MAIN.'/appraisal')->assertInertia(fn (AssertableInertia $p) => $p->where('maxChoices', 3));

        $chosen = [$profiles[0]->id, $profiles[2]->id];
        $this->post(self::MAIN.'/appraisal', $this->request($chosen))->assertRedirect('/appraisal/sent');
        $match = AppraisalMatch::query()->sole();
        $this->assertTrue($match->chosen_by_owner);
        $this->assertEqualsCanonicalizing([$profiles[0]->user_id, $profiles[2]->user_id], $match->agents()->pluck('user_id')->all());
        Notification::assertSentTo([$profiles[0]->user, $profiles[2]->user], AppraisalMatchOffered::class);
        Notification::assertNotSentTo([$profiles[1]->user, $profiles[3]->user], AppraisalMatchOffered::class);
        $this->followingRedirects()->get(self::MAIN.'/appraisal/sent')->assertOk();
    }

    public function test_no_more_than_hq_allows_and_hq_sets_the_number_and_the_wait(): void
    {
        $profiles = collect(['Sam', 'Aisha', 'Ben', 'Tom'])->map(fn ($n) => $this->agent($n));
        $this->post(self::MAIN.'/appraisal', $this->request($profiles->pluck('id')->all()))->assertSessionHasErrors(['match_agents' => 'Choose up to 3 agents.']);

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
            ->put(self::MAIN.'/admin/pricing/lead-fee', ['fee' => '0', 'max_agents' => 5, 'wait_hours' => 2])->assertSessionHas('status', 'lead-fee-saved');
        $this->assertSame(5, app(AppraisalMatches::class)->maxChoices());
        $this->assertSame(120, app(AppraisalMatches::class)->waitMinutes());
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
            ->put(self::MAIN.'/admin/pricing/lead-fee', ['fee' => '0', 'max_agents' => 6])->assertSessionHasErrors('max_agents');
    }

    public function test_the_first_to_fill_the_places_wins_and_the_others_are_told_it_was_taken(): void
    {
        app(Settings::class)->set(AppraisalMatches::MAX_SETTING, 5);
        $profiles = collect(['Sam', 'Aisha', 'Ben', 'Tom'])->map(fn ($n) => $this->agent($n));
        $this->post(self::MAIN.'/appraisal', $this->request($profiles->pluck('id')->all()))->assertRedirect('/appraisal/sent');
        $match = AppraisalMatch::query()->sole();
        $offer = fn (AgentProfile $p) => AppraisalMatchAgent::query()->where('appraisal_match_id', $match->id)->where('user_id', $p->user_id)->firstOrFail();

        foreach ([0, 1, 2] as $i) { // three places while leads are free
            $this->actingAs($profiles[$i]->user)->post(self::MAIN."/agent/appraisal-requests/{$offer($profiles[$i])->id}/accept")->assertSessionHas('status', 'appraisal-accepted');
        }
        Notification::assertSentTo($profiles[3]->user, AppraisalMatchTaken::class);
        Notification::assertNotSentTo($profiles[0]->user, AppraisalMatchTaken::class);
        $this->assertSame('taken', $offer($profiles[3])->status);
    }

    public function test_when_the_chosen_agents_say_no_or_run_out_of_time_the_owner_chooses_more(): void
    {
        $profiles = collect(['Sam', 'Aisha', 'Ben', 'Tom'])->map(fn ($n) => $this->agent($n));
        $this->post(self::MAIN.'/appraisal', $this->request([$profiles[0]->id]))->assertRedirect('/appraisal/sent');
        $match = AppraisalMatch::query()->sole();

        // The only chosen agent declines: the owner is asked straight away, not after the wait.
        $offer = AppraisalMatchAgent::query()->where('appraisal_match_id', $match->id)->firstOrFail();
        $this->actingAs($profiles[0]->user)->post(self::MAIN."/agent/appraisal-requests/{$offer->id}/decline");
        app(AppraisalMatches::class)->tick();
        Notification::assertSentTo(new AnonymousNotifiable, AppraisalMatchChooseMore::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'kate@example.com');
        Notification::assertNotSentTo(new AnonymousNotifiable, AppraisalMatchNobodyYet::class);

        // The signed link lists the agents not asked yet; choosing them asks them and restarts the wait.
        $url = AppraisalMatchChooseMore::url($match->refresh());
        auth()->logout();
        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('platform/appraisal-more')->where('open', true)->has('agents', 3));
        $this->get(self::MAIN."/appraisal/more/{$match->id}")->assertForbidden(); // unsigned
        $action = URL::temporarySignedRoute('main.appraisal.more.store', $match->closes_at, ['match' => $match->id]);
        $this->post($action, ['agents' => [$profiles[1]->id, $profiles[0]->id]])->assertRedirect('/appraisal/sent');
        $this->assertEqualsCanonicalizing([$profiles[0]->user_id, $profiles[1]->user_id], $match->agents()->pluck('user_id')->all()); // Sam not asked twice
        Notification::assertSentTo($profiles[1]->user, AppraisalMatchOffered::class);
        $this->assertNull($match->refresh()->owner_told_at);
        $this->assertTrue($match->due_at->isFuture());
    }

    /** Sprint 71.7 (Wes's minutes, point 9): a signed-in seller's home and mobile are filled in, so the agents show at once. */
    public function test_a_signed_in_sellers_home_is_filled_in(): void
    {
        $seller = User::factory()->create(['phone' => '0412 600 700', 'signed_up_as' => 'seller']);
        Listing::factory()->create(['agency_id' => null, 'seller_id' => $seller->id, 'street_number' => '7', 'street_name' => 'Elm Court',
            'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'property_type' => 'house', 'unit_number' => null]);

        $this->actingAs($seller)->get(self::MAIN.'/appraisal')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('prefill', ['address' => '7 Elm Court', 'suburb' => 'Manly NSW 2095', 'property_type' => 'house', 'phone' => '0412 600 700']));
        auth()->logout();
        $this->get(self::MAIN.'/appraisal')->assertInertia(fn (AssertableInertia $p) => $p->where('prefill', null));
    }
}
