<?php

namespace App\Domain\Identity;

use App\Domain\Storefront\CurrentStorefront;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Throwable;

/**
 * SoldSolo's own wording for the account emails the framework sends: confirming an email address
 * and resetting a password. Short, plain, and named for the site the person signed up on, rather
 * than the framework's "Hello!" and "Regards" (Sprint 26.2).
 */
final class AccountEmails
{
    public static function register(): void
    {
        VerifyEmail::toMailUsing(fn (object $notifiable, string $url): MailMessage => self::verify($notifiable, $url));
        ResetPassword::toMailUsing(fn (object $notifiable, string $token): MailMessage => self::reset($notifiable, $token));
    }

    public static function verify(object $notifiable, string $url): MailMessage
    {
        $site = self::siteName();

        return (new MailMessage)
            ->subject("Confirm your email for {$site}")
            ->greeting(self::greeting($notifiable))
            ->line("Thanks for joining {$site}. Please confirm this is your email address, so we can send you messages from buyers, offers and documents.")
            ->action('Confirm my email', $url)
            ->line('The button works for '.(int) config('auth.verification.expire', 60).' minutes.')
            ->line("If you didn't create an account, you can ignore this email.")
            ->salutation("The {$site} team");
    }

    public static function reset(object $notifiable, string $token): MailMessage
    {
        $site = self::siteName();
        $email = method_exists($notifiable, 'getEmailForPasswordReset') ? $notifiable->getEmailForPasswordReset() : '';
        $url = url(route('password.reset', ['token' => $token, 'email' => $email], false));
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        return (new MailMessage)
            ->subject("Reset your {$site} password")
            ->greeting(self::greeting($notifiable))
            ->line('We got a request to reset the password for your account.')
            ->action('Choose a new password', $url)
            ->line("The button works for {$minutes} minutes.")
            ->line("If you didn't ask for this, you can ignore this email. Your password stays the same.")
            ->salutation("The {$site} team");
    }

    private static function greeting(object $notifiable): string
    {
        $name = trim((string) data_get($notifiable, 'name'));
        $first = $name === '' ? '' : explode(' ', $name)[0];

        return $first === '' ? 'Hi,' : "Hi {$first},";
    }

    /** The storefront the person is on (an agency's own site), or SoldSolo. */
    private static function siteName(): string
    {
        try {
            $name = app(CurrentStorefront::class)->get()?->name;
        } catch (Throwable) {
            $name = null;
        }

        return is_string($name) && $name !== '' ? $name : (string) config('app.name');
    }
}
