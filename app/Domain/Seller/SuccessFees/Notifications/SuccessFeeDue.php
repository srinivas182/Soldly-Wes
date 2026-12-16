<?php

namespace App\Domain\Seller\SuccessFees\Notifications;

use App\Domain\Billing\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sprint 15C.4: the home sold, so the success fee in the seller's package is due to the agency. */
class SuccessFeeDue extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Order $order, public readonly string $address, public readonly string $agency) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $amount = '$'.number_format($this->order->total_cents / 100, 2);

        return (new MailMessage)
            ->subject("Congratulations on selling {$this->address}")
            ->line("Your package with {$this->agency} includes a success fee when your home sells. The fee is {$amount}, including GST.")
            ->action('See and pay the fee', url('/seller/orders/'.$this->order->public_id))
            ->line("Questions about the fee go to {$this->agency}.");
    }
}
