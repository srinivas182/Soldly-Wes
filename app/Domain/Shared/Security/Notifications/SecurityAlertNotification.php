<?php

namespace App\Domain\Shared\Security\Notifications;

use App\Support\Brand;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A security alert for HQ's super admins (Sprint 62.2). */
class SecurityAlertNotification extends Notification
{
    public const TITLES = [
        'failed_logins' => 'Many failed sign-ins',
        'lockout' => 'An account was locked after too many attempts',
        'upload_blocked' => 'An unsafe upload was blocked',
        'account_secured' => 'Someone secured their account ("This wasn\'t me")',
        'staff_new_device' => 'An HQ account signed in on a new device',
    ];

    public function __construct(public readonly string $kind, public readonly string $summary) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $title = self::TITLES[$this->kind] ?? 'Security alert';

        return (new MailMessage)
            ->subject(Brand::name()." security alert: {$title}")
            ->line($this->summary)
            ->line('Time: '.now()->timezone('Australia/Sydney')->format('j M Y, g:i a').' (Sydney).')
            ->action('Open the audit log', url('/admin/audit'))
            ->line('You get this email at most once an hour for the same alert. Every alert is also in the audit log.');
    }
}
