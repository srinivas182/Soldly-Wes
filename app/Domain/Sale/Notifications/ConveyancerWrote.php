<?php

namespace App\Domain\Sale\Notifications;

use App\Domain\Sale\Models\SaleParty;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A conveyancer has written to the seller or agent. */
class ConveyancerWrote extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly SaleParty $party, public readonly string $area) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $listing = $this->party->listing;

        return (new MailMessage)->subject('Message from '.$this->party->label())
            ->line($this->party->label().' ('.$this->party->side.'\'s conveyancer) has sent you a message about '.$listing->displayAddress().'.')
            ->action('Read it', url("/{$this->area}/listings/{$listing->public_id}/legal"));
    }
}
