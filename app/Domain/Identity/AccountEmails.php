<?php

namespace App\Domain\Identity;

use App\Domain\Storefront\CurrentStorefront;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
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
        VerifyEmail::createUrlUsing(fn (object $notifiable): string => self::verifyUrl($notifiable));
        VerifyEmail::toMailUsing(fn (object $notifiable, string $url): MailMessage => self::verify($notifiable, $url));
        ResetPassword::toMailUsing(fn (object $notifiable, string $token): MailMessage => self::reset($notifiable, $token));
    }

    /**
     * The confirm-email link (Sprint 48.28). Signed over the path only, so it still works when the
     * person signs in on another SoldSolo address first (an agency's own site, say) and is sent back.
     * It carries where they were going, such as buying a package, so confirming continues there.
     */
    public static function verifyUrl(object $notifiable): string
    {
        $id = $notifiable instanceof Model ? $notifiable->getKey() : null;
        $email = $notifiable instanceof MustVerifyEmail ? $notifiable->getEmailForVerification() : '';
        $params = ['id' => $id, 'hash' => sha1($email)];
        $next = self::intendedPath();
        if ($next !== null) {
            $params['next'] = $next;
        }

        return url(URL::temporarySignedRoute('verification.verify', Carbon::now()->addMinutes((int) config('auth.verification.expire', 60)), $params, absolute: false));
    }

    /** Where the person was going when they signed up, from the session, as a path on this site. */
    public static function intendedPath(): ?string
    {
        try {
            return request()->hasSession() ? self::nextPath(request()->session()->get('url.intended')) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** A path on this site, or null. Never another site. */
    public static function nextPath(mixed $candidate): ?string
    {
        if (! is_string($candidate) || $candidate === '') {
            return null;
        }
        $parts = str_starts_with($candidate, '//') ? false : parse_url($candidate);
        if ($parts === false || (isset($parts['scheme']) && ! in_array(strtolower($parts['scheme']), ['http', 'https'], true))) {
            return null;
        }
        $path = $parts['path'] ?? '/';
        if (! str_starts_with($path, '/') || str_starts_with($path, '//') || str_contains($path, '\\') || str_starts_with($path, '/verify-email')) {
            return null;
        }
        $path .= isset($parts['query']) ? '?'.$parts['query'] : '';

        return strlen($path) <= 300 ? $path : null;
    }

    public static function verify(object $notifiable, string $url): MailMessage
    {
        $site = self::siteName();

        return (new MailMessage)
            ->subject("Confirm your email for {$site}")
            ->greeting(self::greeting($notifiable))
            ->line("Thanks for joining {$site}. Please confirm this is your email address, so we can send you messages from buyers, offers and documents.")
            ->action('Confirm my email', $url)
            ->line('The button works for '.self::expiryText().'.')
            ->line("If you didn't create an account, you can ignore this email.")
            ->salutation("The {$site} team");
    }

    private static function expiryText(): string
    {
        $minutes = (int) config('auth.verification.expire', 60);

        return $minutes % 60 === 0 && $minutes >= 120 ? ($minutes / 60).' hours' : $minutes.' minutes';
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
