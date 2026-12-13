<?php

namespace App\Domain\Offer\Notifications;

use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Best and final has closed: the offers are ready to compare. */
class OfferRoundClosed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $address, public readonly int $offers) {}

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
            ->subject("Best and final has closed for {$this->address}")
            ->line("Best and final offers for {$this->address} have closed with {$this->offers} open ".($this->offers === 1 ? 'offer' : 'offers').'.')
            ->line('Open '.Brand::name().' to compare them and answer each buyer.');
    }
}
