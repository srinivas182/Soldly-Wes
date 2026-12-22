<?php

namespace App\Domain\Identity\Notifications;

use App\Support\Brand;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The six-digit code that confirms an email address (Sprint 53.2). Sent straight away, not queued. */
class EmailCodeNotification extends Notification
{
    public function __construct(public readonly string $code, public readonly int $minutes, public readonly string $purpose) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $site = Brand::name();

        return (new MailMessage)
            ->subject("{$this->code} is your {$site} code")
            ->greeting('Hi,')
            ->line($this->purpose === 'signup' ? "Enter this code to confirm your email and create your {$site} account:" : "Enter this code to confirm your email on {$site}:")
            ->line("**{$this->code}**")
            ->line("It works for {$this->minutes} minutes. If you didn't ask for it, you can ignore this email.")
            ->salutation("The {$site} team");
    }
}
