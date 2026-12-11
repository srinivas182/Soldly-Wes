<?php

namespace App\Domain\Sale\Notifications;

use App\Domain\Sale\Models\SaleParty;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a conveyancer the seller or agent has written to them; the message itself stays on SoldSolo. */
class SaleMessageReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly SaleParty $party, public readonly string $from) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('New message about '.$this->party->listing->displayAddress())
            ->line("{$this->from} has sent you a message about the sale of ".$this->party->listing->displayAddress().'.')
            ->action('Read it', $this->party->url());
    }
}
