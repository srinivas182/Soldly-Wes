<?php

namespace App\Domain\Inspection\Notifications;

use App\Domain\Listing\Models\Listing;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The seller added or cancelled an inspection time from their page (Sprint 47.1): never a silent change. */
class SellerChangedTimes extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Listing $listing, public readonly string $what, public readonly string $url) {}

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
            ->subject('The seller changed inspection times at '.$this->listing->displayAddress())
            ->line("The seller {$this->what}.")
            ->line('You can change who manages the times on the Inspections page.')
            ->action('See the inspections', $this->url);
    }
}
