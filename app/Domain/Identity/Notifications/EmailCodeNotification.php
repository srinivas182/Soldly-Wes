<?php

namespace App\Domain\Identity\Notifications;

use App\Domain\Shared\Mail\PersonalMailChannel;
use App\Support\Brand;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/** The six-digit code that confirms an email address (Sprint 53.2). Sent straight away, not queued. */
class EmailCodeNotification extends Notification
{
    public function __construct(public readonly string $code, public readonly int $minutes, public readonly string $purpose, public readonly ?string $name = null) {}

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
            ->greeting(($first = PersonalMailChannel::firstName((object) ['name' => $this->name])) !== null ? "Hi {$first}," : 'Hi,')
            ->line($this->purpose === 'signup' ? "Enter this code to confirm your email and create your {$site} account:" : "Enter this code to confirm your email on {$site}:")
            ->line(new HtmlString('<span class="code">'.e($this->code).'</span>')) // Sprint 53.7: the code stands out
            ->line("It works for {$this->minutes} minutes. If you didn't ask for it, you can ignore this email.")
            ->salutation("The {$site} team");
    }
}
