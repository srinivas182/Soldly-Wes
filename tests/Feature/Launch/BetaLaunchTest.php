<?php

namespace Tests\Feature\Launch;

use App\Domain\Agency\Models\Agency;
use App\Domain\Marketing\Models\PartnerEnquiry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 22.4: the launch check, clearing the demo, and beta feedback. */
class BetaLaunchTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_launch_check_lists_what_is_missing_and_fails_until_ready(): void
    {
        config(['app.env' => 'production', 'app.debug' => false, 'app.url' => 'https://soldsolo.com.au', 'soldly.demo.enabled' => true,
            'soldly.demo.test_two_factor_code' => '123456', 'mail.default' => 'log']);

        $this->assertSame(1, Artisan::call('soldly:launch:check'));
        $out = Artisan::output();
        $this->assertStringContainsString('Set SOLDLY_DEMO=false', $out);
        $this->assertStringContainsString('Remove SOLDLY_TEST_TWO_FACTOR_CODE', $out);
        $this->assertStringContainsString('Set SOLDLY_HOUSE_AGENCY_ID', $out);
        $this->assertStringContainsString('Not ready yet', $out);
    }

    public function test_the_launch_check_passes_for_the_beta_when_everything_is_set(): void
    {
        $agency = Agency::factory()->create();
        $agency->forceFill(['licence_verified_at' => now()])->save();
        User::factory()->superAdmin()->withTwoFactor()->create();
        config(['app.env' => 'production', 'app.debug' => false, 'app.url' => 'https://soldsolo.com.au', 'soldly.demo.enabled' => false,
            'soldly.demo.test_two_factor_code' => null, 'soldly.legal.entity_name' => 'SoldSolo Pty Ltd', 'soldly.legal.abn' => '12 345 678 901',
            'soldly.contact.enquiries_email' => 'hello@soldsolo.com.au', 'soldly.contact.support_email' => 'help@soldsolo.com.au',
            'soldly.contact.privacy_email' => 'privacy@soldsolo.com.au', 'mail.default' => 'smtp', 'syndication.house_agency_id' => (string) $agency->id,
            'services.stripe.secret' => 'sk_test_x', 'services.stripe.webhook_secrets' => ['whsec_x'],
            'messaging.twilio.account_sid' => 'AC1', 'messaging.twilio.auth_token' => 'x', 'messaging.twilio.sms_from' => '+61400000000', // Sprint 27.1
            'session.encrypt' => true, 'session.secure' => true]); // Sprint 62.1

        $this->assertSame(0, Artisan::call('soldly:launch:check'));
        $this->assertStringContainsString('Ready for the beta.', Artisan::output());
        // Going live also needs live Stripe keys and the recommended items made required.
        $this->assertSame(1, Artisan::call('soldly:launch:check', ['--live' => true]));
        $this->assertStringContainsString('Set the live STRIPE_KEY', Artisan::output());
    }

    public function test_clearing_the_demo_refuses_in_demo_mode_and_keeps_staff(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create(['email' => 'admin@soldsolo.com.au']);
        User::factory()->create(['email' => 'demo.seller@example.test']);
        Agency::factory()->create();

        config(['soldly.demo.enabled' => true]);
        $this->assertSame(1, Artisan::call('soldly:launch:fresh', ['--force' => true]));
        $this->assertSame(1, Agency::query()->count());

        config(['soldly.demo.enabled' => false]);
        $this->assertSame(0, Artisan::call('soldly:launch:fresh', ['--force' => true]));
        $this->assertSame(0, Agency::query()->count());
        $this->assertNull(User::query()->where('email', 'demo.seller@example.test')->first());
        $kept = User::query()->where('email', 'admin@soldsolo.com.au')->sole();
        $this->assertTrue($kept->isSuperAdmin());
        $this->assertNotNull($kept->two_factor_confirmed_at);
        $this->assertSame($admin->password, $kept->password);
    }

    public function test_beta_testers_can_send_feedback_only_when_it_is_switched_on(): void
    {
        config(['inertia.ssr.enabled' => false, 'mail.default' => 'array']);
        $user = User::factory()->create(['name' => 'Wes Tester']);

        $this->actingAs($user)->post('/feedback', ['kind' => 'problem', 'message' => 'The photo upload spins forever'])->assertNotFound();

        config(['soldly.beta.feedback' => true]);
        $this->get('/buyer')->assertInertia(fn (AssertableInertia $p) => $p->where('betaFeedback', true));
        $this->post('/feedback', ['kind' => 'problem', 'message' => ''])->assertSessionHasErrors(['message' => 'Tell us what happened or what you would like.']);
        $this->post('/feedback', ['kind' => 'problem', 'message' => 'The photo upload spins forever', 'page' => '/seller/listings/abc/edit'])
            ->assertSessionHas('status', 'feedback-sent');

        $enquiry = PartnerEnquiry::query()->sole();
        $this->assertSame('feedback', $enquiry->type->value);
        $this->assertSame('Wes Tester', $enquiry->name);
        $this->assertStringContainsString('Something is not working on /seller/listings/abc/edit', (string) $enquiry->message);
        $this->assertCount(1, app('mailer')->getSymfonyTransport()->messages());

        // A full address from another site is not stored as the page.
        $this->post('/feedback', ['kind' => 'idea', 'message' => 'Add dark mode please', 'page' => 'https://evil.example/x']);
        $this->assertStringNotContainsString('evil', (string) PartnerEnquiry::query()->latest('id')->first()?->message);
    }
}
