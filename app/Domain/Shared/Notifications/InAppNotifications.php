<?php

namespace App\Domain\Shared\Notifications;

use App\Domain\Identity\SignIn\EmailSignInLink;
use App\Domain\Mobile\PhonePush;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;
use Throwable;

/**
 * The notification bell (Sprint 14.7). Every email SoldSolo sends to a signed-up person is also
 * kept as an in-app notification, so there is one place to see what's new. Sign-in and password
 * emails are left out: they're only useful in the inbox they were sent to.
 */
class InAppNotifications
{
    /** @var list<class-string> */
    public const SKIP = [EmailSignInLink::class, ResetPassword::class, VerifyEmail::class];

    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== 'mail' || ! $event->notifiable instanceof User || in_array($event->notification::class, self::SKIP, true)
            || ! method_exists($event->notification, 'toMail')) {
            return;
        }
        try {
            $mail = $event->notification->toMail($event->notifiable);
        } catch (Throwable) {
            return;
        }
        if (! $mail instanceof MailMessage) {
            return;
        }
        $data = [
            'title' => Str::limit($mail->subject !== '' ? $mail->subject : 'Update from '.Brand::name(), 160),
            'body' => Str::limit(trim(str_replace(['**', '__'], '', (string) ($mail->introLines[0] ?? ''))), 240),
            'url' => self::path($mail->actionUrl),
            'action' => $mail->actionText,
        ];
        $event->notifiable->notifications()->create(['id' => (string) Str::uuid(), 'type' => $event->notification::class, 'data' => $data]);
        // The same item on the person's phones, for the kinds they keep on (Sprint 15B.2).
        app(PhonePush::class)->bellItem($event->notifiable, $event->notification::class, ['title' => $data['title'], 'body' => $data['body'], 'url' => $data['url']]);
    }

    /** Links back into SoldSolo are kept as paths, so they work on any of SoldSolo's own domains. */
    public static function path(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }
        $host = parse_url($url, PHP_URL_HOST);
        if ($host === null || $host === parse_url((string) config('app.url'), PHP_URL_HOST)) {
            $path = (string) parse_url($url, PHP_URL_PATH);
            $query = parse_url($url, PHP_URL_QUERY);

            return ($path !== '' ? $path : '/').(is_string($query) ? '?'.$query : '');
        }

        return null; // never send people off-site from the bell
    }
}
