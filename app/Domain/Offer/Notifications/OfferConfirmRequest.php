<?php

namespace App\Domain\Offer\Notifications;

use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\Offers;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** An offer made by phone or email was entered for the buyer: they check it and confirm. */
class OfferConfirmRequest extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Offer $offer) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $address = $this->offer->listing?->displayAddress() ?? 'the property';

        return (new MailMessage)
            ->subject("Please confirm your offer on {$address}")
            ->line("Your offer on {$address} has been written down: ".app(Offers::class)->summary($this->offer).'.')
            ->line('Please check it is right and confirm it, or change it.')
            ->action('Check and confirm', Offers::link($this->offer))
            ->line('If you did not make this offer, ignore this email.');
    }
}
