<?php

namespace App\Domain\Syndication\Notifications;

use App\Domain\Listing\Models\Listing;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A portal refused a listing (Sprint 31.5): the portal's reason and where to fix it. */
class PortalListingRefused extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Listing $listing, public readonly string $portal, public readonly string $reason, public readonly string $fixUrl) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->portal} refused {$this->listing->displayAddress()}")
            ->line("{$this->portal} didn't take {$this->listing->displayAddress()}. It said:")
            ->line($this->reason)
            ->action('Fix the listing', $this->fixUrl)
            ->line('Once it is fixed, the listing goes to '.$this->portal.' again by itself.');
    }
}
