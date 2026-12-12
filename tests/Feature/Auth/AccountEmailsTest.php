<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The email-confirmation and password-reset emails use SoldSolo's own words (Sprint 26.2, S-05). */
class AccountEmailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_confirmation_email_is_plain_and_branded(): void
    {
        config(['app.name' => 'SoldSolo']);
        $user = User::factory()->unverified()->create(['name' => 'Olivia Grant']);

        $mail = (new VerifyEmail)->toMail($user);

        $this->assertSame('Confirm your email for SoldSolo', $mail->subject);
        $this->assertSame('Hi Olivia,', $mail->greeting);
        $this->assertSame('Confirm my email', $mail->actionText);
        $this->assertStringContainsString('/verify-email/', (string) $mail->actionUrl);
        $this->assertSame('The SoldSolo team', $mail->salutation);
    }

    public function test_the_password_reset_email_is_plain_and_branded(): void
    {
        config(['app.name' => 'SoldSolo']);
        $user = User::factory()->create(['name' => 'Olivia Grant', 'email' => 'olivia@example.test']);

        $mail = (new ResetPassword('token-123'))->toMail($user);

        $this->assertSame('Reset your SoldSolo password', $mail->subject);
        $this->assertSame('Choose a new password', $mail->actionText);
        $this->assertStringContainsString('/reset-password/token-123?email=olivia%40example.test', (string) $mail->actionUrl);
        $this->assertStringNotContainsString('Hello!', implode(' ', $mail->introLines));
    }
}
