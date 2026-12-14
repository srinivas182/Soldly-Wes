<?php

namespace App\Domain\Sre\Notifications;

use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A principal invites an agent to set up their socialrealestate.ai account (Sprint 31.3). */
class SreAccountInvite extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $agency, public readonly string $principal) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->agency}: set up your socialrealestate.ai account")
            ->greeting('Hi,')
            ->line("{$this->principal} at {$this->agency} would like your listings to reach socialrealestate.ai under your own name.")
            ->line(('We can create your account with your '.Brand::name().' profile details. You see exactly what is shared before you agree, and nothing is sent until you do.'))
            ->action('See what would be shared', url('/agent/socialrealestate'))
            ->line('You can disconnect at any time. Your socialrealestate.ai account stays yours.');
    }
}
