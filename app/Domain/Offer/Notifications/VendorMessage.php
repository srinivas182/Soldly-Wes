<?php

namespace App\Domain\Offer\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The vendor answered an offer, or sent their agent a message, from their offers link. */
class VendorMessage extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $address, public readonly string $text, public readonly string $url) {}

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
            ->subject("The vendor of {$this->address} wrote about offers")
            ->line($this->text)
            ->action('Open the offers room', $this->url);
    }
}
