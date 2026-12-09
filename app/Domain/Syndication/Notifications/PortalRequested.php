<?php

namespace App\Domain\Syndication\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PortalRequested extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $agency, public readonly string $portal, public readonly ?string $website) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Portal request: {$this->portal}")
            ->line("{$this->agency} would like to send listings to {$this->portal}.")
            ->line('Website: '.($this->website ?? 'not given'))
            ->line('Add it to the portal directory in the admin area once the portal confirms our feed.');
    }
}
