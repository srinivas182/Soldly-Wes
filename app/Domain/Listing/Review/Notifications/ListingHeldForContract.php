<?php

namespace App\Domain\Listing\Review\Notifications;

use App\Domain\Listing\Models\Listing;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The listing is approved and goes live as soon as the contract bundle arrives (Sprint 17.1). */
class ListingHeldForContract extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Listing $listing) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Your listing is approved')
            ->line("Good news: {$this->listing->displayAddress()} has been approved.")
            ->line('Your state needs the contract ready before a home is advertised, so the listing goes live the moment the conveyancer puts it in your vault. You don\'t need to do anything.')
            ->action('See your contract', url('/seller/listings/'.$this->listing->public_id.'/contract'));
    }
}
