<?php

namespace App\Domain\Syndication\Notifications;

use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** An agency asks to list through Soldly's portal account (Sprint 32.2). */
class SoldlyLinkRequested extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $agency, public readonly string $portal) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->agency} asks to list on {$this->portal} through ".Brand::name().'')
            ->line("{$this->agency} would like its listings to go to {$this->portal} through ".Brand::name()."'s account.")
            ->line('Check the agency\'s licence, add its agents\' IDs if you have them, then approve or decline.')
            ->action('Open portal links', url('/admin/portal-links'));
    }
}
