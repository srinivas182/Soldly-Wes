<?php

namespace Tests\Feature\Network;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Billing\Models\StripeEvent;
use App\Domain\Billing\Stripe\StripeEventRouter;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Review\ListingApprovals;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Network\LicenceRules;
use App\Domain\Network\Models\MembershipType;
use App\Domain\Network\Models\Network;
use App\Domain\Network\Models\NetworkMember;
use App\Domain\Network\NetworkMembers;
use App\Domain\Network\Notifications\NetworkNotice;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Storefront\Models\StorefrontPaymentAccount;
use App\Models\User;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 18.1: independent agents join a network, sign, pay their own fee, and pause when a licence or payment lapses. */
class NetworkMembersTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'http://harbour.stores.soldly.test';

    private const APP = 'http://localhost';

    private const HOUSE = 'http://homes.soldly.test';

    private Agency $agency;

    private User $principal;

    private Network $network;

    private MembershipType $member;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test',
            'soldly.domains.platform' => 'localhost', 'services.stripe.secret' => 'sk_test_123']);
        Notification::fake();
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Network', 'licence_number' => '123456', 'licence_state' => 'QLD']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour Network', 'slug' => 'harbour']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Pat Principal']);
        $this->network = Network::query()->create(['agency_id' => $this->agency->id, 'enabled' => true, 'join_open' => true]);
        $this->member = MembershipType::query()->create(['agency_id' => $this->agency->id, 'name' => 'Member', 'monthly_fee_cents' => 9900, 'trial_days' => 14]);
    }

    /** @return array<string, mixed> */
    private function application(array $overrides = []): array
    {
        return ['membership_type_id' => $this->member->id, 'name' => 'Jane Smith', 'email' => 'Jane@Example.test', 'mobile' => '0400 111 222', 'state' => 'NSW',
            'licence_basis' => 'own', 'licence_kind' => 'Class 2 licence', 'licence_number' => '20123456', 'licence_expires_at' => now()->addYear()->toDateString(),
            'other_agency' => 'Smith Property', 'agree' => true, ...$overrides];
    }

    private function connectStripe(): void
    {
        StorefrontPaymentAccount::query()->create(['storefront_id' => $this->agency->storefront->id, 'stripe_account_id' => 'acct_harbour', 'status' => 'active',
            'charges_enabled' => true, 'payouts_enabled' => true, 'details_submitted' => true]);
    }

    /** Apply, check and approve, returning the "finish joining" token from the email. */
    private function approved(array $overrides = []): array
    {
        $this->post(self::SITE.'/join-our-network', $this->application($overrides))->assertSessionHasNoErrors();
        $member = NetworkMember::query()->latest('id')->firstOrFail();
        $this->actingAs($this->principal)->post(self::APP."/agency/network/members/{$member->id}/check", ['confirm' => true, 'note' => 'NSW register'])->assertSessionHasNoErrors();
        $this->actingAs($this->principal)->post(self::APP."/agency/network/members/{$member->id}/approve")->assertSessionHasNoErrors();
        $token = null;
        Notification::assertSentOnDemand(NetworkNotice::class, function (NetworkNotice $n) use (&$token) {
            if ($n->kind === 'approved') {
                $token = substr((string) $n->url, strrpos((string) $n->url, '/') + 1);
            }

            return $n->kind === 'approved';
        });
        auth()->logout();

        return [$member->refresh(), (string) $token];
    }

    public function test_the_join_page_shows_only_when_the_network_takes_applications(): void
    {
        $this->get(self::SITE.'/join-our-network')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('storefront/network-join')
            ->where('types.0.name', 'Member')->where('types.0.monthly_fee_cents', 9900)->has('states', 8)->where('storefront.has_network_join', true));
        $this->get(self::APP.'/join-our-network')->assertNotFound();

        $this->network->update(['join_open' => false]);
        $this->get(self::SITE.'/join-our-network')->assertNotFound();
        $this->get(self::HOUSE.'/join-our-network')->assertNotFound();
    }

    public function test_an_application_is_checked_against_the_state_licence_rules(): void
    {
        $this->post(self::SITE.'/join-our-network', $this->application(['licence_expires_at' => now()->subDay()->toDateString(), 'agree' => false]))
            ->assertSessionHasErrors(['licence_expires_at', 'agree']);
        $this->post(self::SITE.'/join-our-network', $this->application(['state' => 'QLD', 'licence_basis' => 'registered', 'licence_kind' => 'Real estate salesperson registration']))
            ->assertSessionHas('status');
        $this->post(self::SITE.'/join-our-network', $this->application(['state' => 'QLD']))->assertSessionHasErrors('email'); // one application at a time

        $member = NetworkMember::query()->sole();
        $this->assertSame(['applied', 'jane@example.test', 'employee'], [$member->status, $member->email, $member->employment]);
        Notification::assertSentTo($this->principal, NetworkNotice::class, fn (NetworkNotice $n) => $n->kind === 'applied');

        $rules = app(LicenceRules::class);
        $problems = $rules->problems($member);
        $this->assertCount(2, $problems); // works for another agency, and no licensee in charge in QLD
        $this->assertStringContainsString('only work for one agency', $problems[0]);

        $url = self::APP."/agency/network/members/{$member->id}";
        $this->actingAs($this->principal)->post("{$url}/approve")->assertSessionHasErrors('licence'); // check the register first
        $this->actingAs($this->principal)->post("{$url}/check", [])->assertSessionHasErrors('confirm');
        $this->actingAs($this->principal)->post("{$url}/check", ['confirm' => true])->assertSessionHasNoErrors();
        $this->actingAs($this->principal)->post("{$url}/approve")->assertSessionHasErrors('licence'); // the rules still fail

        $this->actingAs($this->principal)->put(self::APP.'/agency/network/licensees', ['licensees' => [['state' => 'QLD', 'user_id' => $this->principal->id, 'licence_number' => '3001234']]])
            ->assertSessionHasNoErrors();
        $member->update(['other_agency' => null]);
        $this->actingAs($this->principal)->post("{$url}/approve")->assertSessionHasNoErrors();
        $this->assertSame(['approved', $this->principal->id], [$member->refresh()->status, $member->supervisor_user_id]);

        $this->actingAs(User::factory()->memberOf($this->agency, AgencyRole::Agent)->create())->get(self::APP.'/agency/network')->assertForbidden();
    }

    public function test_an_approved_agent_signs_and_pays_their_own_fee_on_the_networks_stripe_account(): void
    {
        $this->connectStripe();
        Http::fake([
            'api.stripe.com/v1/checkout/sessions/cs_1*' => Http::response(['id' => 'cs_1', 'mode' => 'subscription', 'status' => 'complete', 'subscription' => 'sub_1', 'customer' => 'cus_1',
                'metadata' => ['network_member_id' => '0']]),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.test/cs_1']),
        ]);
        [$member, $token] = $this->approved();
        $base = self::APP."/network/join/{$token}";

        $this->get($base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('network/finish-joining')
            ->where('member.email', 'jane@example.test')->where('account', null)->where('has_account', false));
        $this->post("{$base}/register", ['name' => 'Jane Smith', 'password' => 'a-long-password-1', 'password_confirmation' => 'a-long-password-1'])->assertSessionHasNoErrors();
        $this->post("{$base}/sign", ['name' => 'Someone Else', 'agree' => true])->assertSessionHasErrors('name');
        $this->post("{$base}/sign", ['name' => 'jane  smith', 'agree' => true])->assertSessionHasNoErrors();
        $member->refresh();
        $this->assertSame(['approved', 1, 'jane  smith'], [$member->status, $member->agreement_version, $member->agreement_signed_name]);
        $this->assertSame(64, strlen((string) $member->agreement_hash));

        $this->post("{$base}/pay")->assertRedirect('https://checkout.stripe.test/cs_1');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.stripe.com/v1/checkout/sessions' && $r->header('Stripe-Account') === ['acct_harbour']
            && $r['mode'] === 'subscription' && $r['line_items'][0]['price_data']['unit_amount'] === 9900 && $r['subscription_data']['application_fee_percent'] === 10.0
            && $r['subscription_data']['trial_period_days'] === 14);

        $this->get("{$base}/done?session=cs_1")->assertRedirect('/agent');
        $member->refresh();
        $this->assertSame(['active', 'sub_1'], [$member->status, $member->stripe_subscription_id]);
        $user = User::query()->where('email', 'jane@example.test')->sole();
        $this->assertSame(AgencyRole::Agent, AgencyMembership::query()->where('agency_id', $this->agency->id)->where('user_id', $user->id)->sole()->role);
        $this->assertSame('20123456', AgentProfile::query()->withoutGlobalScopes()->where('user_id', $user->id)->value('licence_number'));
        Notification::assertSentTo($user, NetworkNotice::class, fn (NetworkNotice $n) => $n->kind === 'agreement');
        $this->get("{$base}/done")->assertRedirect('/agent'); // the link is used up, and harmless

        $this->actingAs($user)->get(self::APP.'/agent/network')->assertInertia(fn (AssertableInertia $page) => $page->component('areas/agent/network')
            ->where('member.status', 'active')->where('member.fee_cents', 9900));
        $this->actingAs($user)->get(self::APP.'/agent')->assertInertia(fn (AssertableInertia $page) => $page->where('network.status', 'active'));
    }

    public function test_a_free_membership_starts_when_the_agreement_is_signed_and_existing_users_sign_in(): void
    {
        $this->member->update(['monthly_fee_cents' => 0]);
        $existing = User::factory()->create(['email' => 'jane@example.test', 'name' => 'Jane Smith']);
        [$member, $token] = $this->approved();

        $this->get(self::APP."/network/join/{$token}")->assertInertia(fn (AssertableInertia $page) => $page->where('has_account', true));
        $this->get(self::APP."/network/join/{$token}/continue")->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->post(self::APP."/network/join/{$token}/sign", ['name' => 'Jane Smith', 'agree' => true])->assertSessionHasErrors('name');
        $this->actingAs($existing)->post(self::APP."/network/join/{$token}/sign", ['name' => 'Jane Smith', 'agree' => true])->assertRedirect('/agent');
        $this->assertSame('active', $member->refresh()->status);
        $this->get(self::APP."/network/join/{$token}")->assertNotFound(); // used
    }

    public function test_a_lapsed_payment_or_licence_pauses_publishing_until_it_is_fixed(): void
    {
        $this->seed(SellerPackageSeeder::class);
        $this->member->update(['monthly_fee_cents' => 0]);
        [$member, $token] = $this->approved();
        $user = User::factory()->create(['email' => 'jane@example.test', 'name' => 'Jane Smith']);
        $this->actingAs($user)->post(self::APP."/network/join/{$token}/sign", ['name' => 'Jane Smith', 'agree' => true]);
        $member->refresh()->forceFill(['stripe_subscription_id' => 'sub_9'])->save();
        $listing = Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $user->id, 'status' => ListingStatus::Draft,
            'seller_package_id' => SellerPackage::query()->whereNull('storefront_id')->value('id')]);
        $members = app(NetworkMembers::class);

        $event = fn (string $type, array $object, ?string $account = 'acct_harbour') => app(StripeEventRouter::class)->handle(new StripeEvent(['stripe_id' => 'evt_'.uniqid(), 'type' => $type, 'account' => $account, 'payload' => ['data' => ['object' => $object]]]));
        $event('customer.subscription.updated', ['id' => 'sub_9', 'status' => 'unpaid'], null); // SoldSolo's own account: not a network fee
        $this->assertSame('active', $member->refresh()->status);
        $event('invoice.payment_failed', ['subscription' => 'sub_9']);
        Notification::assertSentTo($user, NetworkNotice::class, fn (NetworkNotice $n) => $n->kind === 'payment_failed');
        $event('customer.subscription.updated', ['id' => 'sub_9', 'status' => 'unpaid']);
        $this->assertSame(['paused', 'payment'], [$member->refresh()->status, $member->paused_reason]);
        try {
            app(ListingApprovals::class)->submit($listing, $user);
            $this->fail('A paused agent could submit a listing.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('paused', (string) collect($e->errors())->flatten()->first());
        }
        $members->subscriptionChanged(['id' => 'sub_9', 'status' => 'active']);
        $this->assertSame('active', $member->refresh()->status);
        app(ListingApprovals::class)->submit($listing, $user);
        $this->assertSame(ListingStatus::PendingApproval, $listing->refresh()->status);

        // Licence: reminders once at each threshold, then a pause the day after it expires.
        $member->update(['licence_expires_at' => now()->addDays(25)->toDateString()]);
        $this->artisan('soldly:network:licences')->expectsOutputToContain('Paused for an expired licence: 0.');
        $this->artisan('soldly:network:licences');
        Notification::assertSentToTimes($user, NetworkNotice::class, 6); // agreement, joined, payment failed, paused, resumed, and one licence reminder
        $member->update(['licence_expires_at' => now()->subDay()->toDateString()]);
        $this->artisan('soldly:network:licences')->expectsOutputToContain('Paused for an expired licence: 1.');
        $this->assertSame(['paused', 'licence'], [$member->refresh()->status, $member->paused_reason]);

        $this->actingAs($user)->post(self::APP.'/agent/network/licence', ['licence_number' => '20999999', 'licence_expires_at' => now()->addYears(3)->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame('paused', $member->refresh()->status); // until the network checks it
        $this->assertNull($member->licence_checked_at);
        $this->actingAs($this->principal)->post(self::APP."/agency/network/members/{$member->id}/check", ['confirm' => true])->assertSessionHasNoErrors();
        $this->assertSame('active', $member->refresh()->status);
        $this->assertSame('20999999', AgentProfile::query()->withoutGlobalScopes()->where('user_id', $user->id)->value('licence_number'));
    }

    public function test_the_network_manages_types_and_settings_and_members_can_leave(): void
    {
        Http::fake();
        $this->connectStripe();
        $this->actingAs($this->principal)->get(self::APP.'/agency/network')->assertInertia(fn (AssertableInertia $page) => $page->component('areas/agency/network')
            ->where('available', true)->where('network.payments_ready', true)->has('types', 1)->where('network.join_url', self::SITE.'/join-our-network'));
        $this->actingAs($this->principal)->post(self::APP.'/agency/network/types', ['name' => 'Associate', 'monthly_fee' => '49.50', 'trial_days' => 0, 'can_list' => false])->assertSessionHasNoErrors();
        $this->assertSame([4950, false], [MembershipType::query()->where('name', 'Associate')->value('monthly_fee_cents'), MembershipType::query()->where('name', 'Associate')->value('can_list')]);
        $this->actingAs($this->principal)->put(self::APP.'/agency/network', ['enabled' => true, 'join_open' => true, 'agreement_title' => 'Our agreement', 'agreement_body' => 'Be good.'])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, $this->network->refresh()->agreement_version);

        $this->member->update(['monthly_fee_cents' => 0]);
        [$member, $token] = $this->approved();
        $user = User::factory()->create(['email' => 'jane@example.test', 'name' => 'Jane Smith']);
        $this->actingAs($user)->post(self::APP."/network/join/{$token}/sign", ['name' => 'Jane Smith', 'agree' => true]);
        $member->refresh()->forceFill(['stripe_subscription_id' => 'sub_5'])->save();

        $this->actingAs($user)->post(self::APP.'/agent/network/leave', [])->assertSessionHasErrors('confirm');
        $this->actingAs($user)->post(self::APP.'/agent/network/leave', ['confirm' => true])->assertRedirect('/dashboard');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_contains($r->url(), '/v1/subscriptions/sub_5') && $r->header('Stripe-Account') === ['acct_harbour']);
        $this->assertSame('left', $member->refresh()->status);
        $this->assertSame('removed', AgencyMembership::query()->where('agency_id', $this->agency->id)->where('user_id', $user->id)->value('status')->value);
        Notification::assertSentTo($this->principal, NetworkNotice::class, fn (NetworkNotice $n) => $n->kind === 'ended');
    }
}
