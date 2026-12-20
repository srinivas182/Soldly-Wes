<?php

namespace Tests\Feature\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyInvitation;
use App\Domain\Agency\Notifications\LicenceVerified;
use App\Domain\Agency\Notifications\TeamInvitation;
use App\Domain\Agency\Subscriptions\AgencyBilling;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Shared\Outbox\Outbox;
use App\Domain\Shared\Outbox\OutboxEvent;
use App\Domain\Syndication\Consumers\SyndicationConsumer;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Jobs\SendToPortal;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\PortalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class TeamAndLicenceTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AgencyPlanSeeder::class);
        Notification::fake();
        $this->agency = Agency::factory()->pending()->create();
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        app(AgencyBilling::class)->startTrial($this->agency, AgencyPlan::query()->where('slug', 'starter')->firstOrFail(), BillingInterval::Month);
    }

    private function token(): string
    {
        $token = null;
        Notification::assertSentTo(new AnonymousNotifiable, TeamInvitation::class, function (TeamInvitation $n) use (&$token) {
            $token = $n->token;

            return true;
        });

        return (string) $token;
    }

    public function test_principals_invite_and_new_people_join_by_setting_a_password(): void
    {
        $this->actingAs($this->principal)->post('/agency/team/invitations', ['email' => 'Sam@Agent.test', 'role' => 'agent'])->assertSessionHasNoErrors();
        $invitation = AgencyInvitation::query()->sole();
        $this->assertSame('sam@agent.test', $invitation->email);
        $this->assertNotSame($this->token(), $invitation->token_hash);
        $this->assertSame(hash('sha256', $this->token()), $invitation->token_hash);

        auth()->logout();
        $this->get('/invitations/'.$this->token())->assertInertia(fn (AssertableInertia $page) => $page
            ->component('auth/accept-invitation')
            ->where('valid', true)
            ->where('agency', $this->agency->name)
            ->where('hasAccount', false));

        $this->post('/invitations/'.$this->token().'/register', ['name' => 'Sam Agent', 'password' => 'a-long-Passw0rd!', 'password_confirmation' => 'a-long-Passw0rd!'])
            ->assertRedirect('/agent');

        $sam = User::query()->where('email', 'sam@agent.test')->sole();
        $this->assertAuthenticatedAs($sam);
        $this->assertNotNull($sam->email_verified_at);
        $this->assertSame(AgencyRole::Agent, $sam->roleIn($this->agency));
        $this->assertNotNull($invitation->refresh()->accepted_at);

        $this->post('/invitations/'.$this->token().'/accept')->assertSessionHasErrors('invitation'); // used
    }

    public function test_existing_users_accept_with_the_invited_email_only(): void
    {
        $existing = User::factory()->create(['email' => 'alex@agent.test']);
        $this->actingAs($this->principal)->post('/agency/team/invitations', ['email' => 'alex@agent.test', 'role' => 'admin']);
        $token = $this->token();

        $this->actingAs(User::factory()->create())->post('/invitations/'.$token.'/accept')->assertSessionHasErrors('invitation');
        $this->actingAs($existing)->post('/invitations/'.$token.'/accept')->assertRedirect('/agency');
        $this->assertSame(AgencyRole::Admin, $existing->roleIn($this->agency));
    }

    public function test_expired_invitations_do_not_work(): void
    {
        $this->actingAs($this->principal)->post('/agency/team/invitations', ['email' => 'late@agent.test', 'role' => 'agent']);
        $token = $this->token();
        $this->travel(8)->days();
        auth()->logout();

        $this->get('/invitations/'.$token)->assertInertia(fn (AssertableInertia $page) => $page->where('valid', false));
        $this->post('/invitations/'.$token.'/register', ['name' => 'Late', 'password' => 'a-long-Passw0rd!', 'password_confirmation' => 'a-long-Passw0rd!'])->assertNotFound();
    }

    public function test_the_plan_limits_team_size(): void
    {
        // Starter: 5 members. The principal is one.
        foreach (range(1, 4) as $i) {
            $this->actingAs($this->principal)->post('/agency/team/invitations', ['email' => "a{$i}@agent.test", 'role' => 'agent'])->assertSessionHasNoErrors();
        }
        $this->actingAs($this->principal)->post('/agency/team/invitations', ['email' => 'a5@agent.test', 'role' => 'agent'])
            ->assertSessionHasErrors(['email' => 'Your Starter plan includes 5 team members. Change plan in Billing to add more.']);

        // Re-sending an invitation does not use another place.
        $this->actingAs($this->principal)->post('/agency/team/invitations', ['email' => 'a1@agent.test', 'role' => 'agent'])->assertSessionHasNoErrors();

        $this->actingAs($this->principal)->get('/agency/team')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/team')
            ->where('limit', 5)
            ->where('used', 5)
            ->has('invitations', 4));

        $revoke = AgencyInvitation::query()->where('email', 'a2@agent.test')->sole();
        $this->actingAs($this->principal)->delete('/agency/team/invitations/'.$revoke->id)->assertRedirect();
        $this->actingAs($this->principal)->post('/agency/team/invitations', ['email' => 'a5@agent.test', 'role' => 'agent'])->assertSessionHasNoErrors();
    }

    public function test_agents_cannot_invite_and_admins_cannot_invite_principals(): void
    {
        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->post('/agency/team/invitations', ['email' => 'x@agent.test', 'role' => 'agent'])->assertForbidden();

        $admin = User::factory()->memberOf($this->agency, AgencyRole::Admin)->create();
        $this->actingAs($admin)->post('/agency/team/invitations', ['email' => 'x@agent.test', 'role' => 'principal'])->assertSessionHasErrors('role');
        $this->actingAs($this->principal)->post('/agency/team/invitations', ['email' => $agent->email, 'role' => 'agent'])->assertSessionHasErrors('email');
    }

    public function test_portal_publishing_waits_for_the_licence_check(): void
    {
        $this->seed(PortalSeeder::class);
        $listing = Listing::factory()->create(['agency_id' => $this->agency->id]);
        $state = ListingPortalState::query()->create(['listing_id' => $listing->id, 'portal_id' => Portal::query()->firstOrFail()->id, 'status' => PortalListingStatus::Live]);
        app(Outbox::class)->flush();

        $event = OutboxEvent::query()->where('aggregate_id', $listing->id)->latest('id')->firstOrFail();
        app(SyndicationConsumer::class)->handle($event);
        $this->assertSame(PortalListingStatus::OnHold, $state->refresh()->status);

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/agencies?filter=licence')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/agencies')
            ->where('counts.licence', 1)
            ->where('agencies.data.0.licence_verified_at', null));

        Queue::fake([SendToPortal::class]);
        $this->actingAs($admin)->post('/admin/agencies/'.$this->agency->id.'/licence')->assertRedirect();
        // Sent straight away, not left for the daily "stuck listings" job (Wes demo guide, 20 Dec 2026).
        Queue::assertPushed(SendToPortal::class, fn (SendToPortal $job) => $job->stateId === $state->id);

        $this->agency->refresh();
        $this->assertTrue($this->agency->isLicenceVerified());
        $this->assertSame(AgencyStatus::Active, $this->agency->status);
        $this->assertSame(PortalListingStatus::Queued, $state->refresh()->status);
        Notification::assertSentTo($this->principal, LicenceVerified::class);

        // Changing the licence means it is checked again.
        $this->actingAs($this->principal)->put('/agency/setup/details', ['name' => $this->agency->name, 'phone' => '02 9000 1234', 'licence_number' => 'NEW-1', 'licence_state' => 'VIC'])->assertSessionHasNoErrors();
        $this->assertFalse($this->agency->refresh()->isLicenceVerified());
        $this->assertSame(AgencyStatus::Pending, $this->agency->status);
    }

    public function test_only_platform_staff_verify_licences(): void
    {
        $this->actingAs($this->principal)->post('/admin/agencies/'.$this->agency->id.'/licence')->assertForbidden();
    }

    public function test_storefront_brand_and_logo(): void
    {
        Storage::fake('public');
        $this->agency->storefront()->create(['name' => 'Old', 'slug' => $this->agency->slug]);

        $this->actingAs($this->principal)->post('/agency/setup/brand', [
            'name' => 'Harbour Private Sale',
            'tagline' => 'Sell your way',
            'primary_color' => '#1e3a5f',
            'logo' => UploadedFile::fake()->image('logo.png', 400, 120),
        ])->assertSessionHasNoErrors();

        $storefront = $this->agency->storefront()->sole();
        $this->assertSame('Harbour Private Sale', $storefront->name);
        $this->assertSame('#1E3A5F', $storefront->primary_color);
        $this->assertNotNull($storefront->logo_path);
        Storage::disk('public')->assertExists((string) $storefront->logo_path);

        $this->actingAs($this->principal)->post('/agency/setup/brand', [
            'name' => 'Harbour Private Sale',
            'primary_color' => '#1E3A5F',
            'logo' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'),
        ])->assertSessionHasErrors('logo');

        $old = (string) $storefront->logo_path;
        $this->actingAs($this->principal)->post('/agency/setup/brand', ['name' => 'Harbour', 'primary_color' => '#1E3A5F', 'remove_logo' => true])->assertSessionHasNoErrors();
        $this->assertNull($storefront->refresh()->logo_path);
        Storage::disk('public')->assertMissing($old);

        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->post('/agency/setup/brand', ['name' => 'Hacked', 'primary_color' => '#000000'])->assertForbidden();
    }
}
