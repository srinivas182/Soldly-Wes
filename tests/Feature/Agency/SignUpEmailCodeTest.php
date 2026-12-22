<?php

namespace Tests\Feature\Agency;

use App\Domain\Identity\EmailCodes\EmailCode;
use App\Domain\Identity\Notifications\EmailCodeNotification;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 53.2 (owner test 1c, 1d, 1g): the email code before the account is made, the thank-you page, and codes on "confirm your email". */
class SignUpEmailCodeTest extends TestCase
{
    use RefreshDatabase;

    private ?string $code = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.demo.test_email_code' => false]);
        $this->seed(AgencyPlanSeeder::class);
        Notification::fake();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return [
            'plan' => 'pro', 'interval' => 'month', 'agents' => 2, 'agency_name' => 'Srini Realty', 'slug' => 'srini-realty',
            'abn' => '51 824 753 556', 'legal_name' => 'Srini Realty Pty Ltd', 'gst_registered' => true, 'licence_number' => 'abc-12345', 'licence_state' => 'NSW',
            'phone' => '0776 073 273', 'terms' => true, 'name' => 'Srini', 'email' => 'srini@example.com.au', 'password' => 'a-long-Passw0rd!',
            'password_confirmation' => 'a-long-Passw0rd!', ...$overrides,
        ];
    }

    private function sentCode(string $email): string
    {
        $code = '';
        Notification::assertSentTo(new AnonymousNotifiable, EmailCodeNotification::class, function (EmailCodeNotification $n, array $channels, AnonymousNotifiable $to) use ($email, &$code) {
            $code = $n->code;

            return ($to->routes['mail'] ?? null) === $email;
        });

        return $code;
    }

    public function test_the_account_is_made_only_with_the_emailed_code_and_starts_confirmed(): void
    {
        $this->postJson('http://localhost/agencies/join/email-code', ['email' => 'srini@example.com.au'])
            ->assertOk()->assertJson(['sent' => true, 'minutes' => 15, 'test_code' => false]);
        $code = $this->sentCode('srini@example.com.au');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        $this->post('http://localhost/agencies/join', $this->form())->assertSessionHasErrors(['email_code' => 'Enter the 6-digit code we emailed you.']);
        $this->post('http://localhost/agencies/join', $this->form(['email_code' => $code === '000000' ? '111111' : '000000']))->assertSessionHasErrors('email_code');
        $this->assertDatabaseMissing('users', ['email' => 'srini@example.com.au']);

        $this->post('http://localhost/agencies/join', $this->form(['email_code' => $code]))->assertRedirect(route('agencies.join.thanks'));
        $user = User::query()->where('email', 'srini@example.com.au')->firstOrFail();
        $this->assertTrue($user->hasVerifiedEmail());

        $this->get('http://localhost/agencies/join/thank-you')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('platform/join-thanks')->where('name', 'Srini')->where('agency', 'Srini Realty')->where('plan', 'Pro')->whereNot('trialEnds', null));
    }

    public function test_a_code_is_not_sent_for_an_email_that_has_an_account(): void
    {
        User::factory()->create(['email' => 'taken@example.com.au']);
        $this->postJson('http://localhost/agencies/join/email-code', ['email' => 'taken@example.com.au'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email' => 'There is already an account with this email. Sign in instead.']);
        Notification::assertNothingSent();
    }

    public function test_five_wrong_tries_use_the_code_up(): void
    {
        $codes = app(EmailCode::class);
        $codes->send('a@example.com.au', 'signup');
        $code = $this->sentCode('a@example.com.au');
        $wrong = $code === '999999' ? '999998' : '999999';
        foreach (range(1, EmailCode::TRIES) as $ignored) {
            $this->assertFalse($codes->check('a@example.com.au', $wrong, 'signup'));
        }
        $this->assertFalse($codes->check('a@example.com.au', $code, 'signup'));
        $this->assertFalse($codes->check('a@example.com.au', EmailCode::TEST_CODE, 'signup')); // not on a live site
    }

    public function test_the_test_site_accepts_123456(): void
    {
        config(['soldly.demo.enabled' => true]);
        $this->assertTrue(app(EmailCode::class)->check('anyone@example.com.au', '123 456', 'signup'));
    }

    public function test_an_existing_account_confirms_its_email_with_a_code(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'old@example.com.au']);
        $this->actingAs($user)->get('/verify-email')->assertInertia(fn (AssertableInertia $p) => $p->where('email', 'old@example.com.au')->where('testCode', false));
        $this->actingAs($user)->post('/verify-email/code/send')->assertSessionHas('status', 'verification-code-sent');
        $code = $this->sentCode('old@example.com.au');

        $this->actingAs($user)->post('/verify-email/code', ['code' => '12'])->assertSessionHasErrors('code');
        $this->assertFalse($user->fresh()?->hasVerifiedEmail());
        $this->actingAs($user)->post('/verify-email/code', ['code' => $code])->assertRedirect();
        $this->assertTrue($user->fresh()?->hasVerifiedEmail());
    }
}
