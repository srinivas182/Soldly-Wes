<?php

namespace App\Domain\Syndication\Notifications;

use App\Domain\Listing\Models\Listing;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PortalSendFailed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Listing $listing, public readonly string $portal) {}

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
            ->subject("{$this->portal} did not take {$this->listing->displayAddress()}")
            ->line("We tried several times to send {$this->listing->displayAddress()} to {$this->portal}, but it could not be reached.")
            ->line('We will try again on the next change to the listing. You can also send it again from the Portals page.')
            ->action('Open the Portals page', rtrim((string) config('app.url'), '/').'/agency/portals');
    }
}
