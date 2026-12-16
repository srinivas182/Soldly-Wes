<?php

namespace App\Domain\Sre\Notifications;

use App\Domain\Sre\SrePayment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** An SRE package is waiting to be paid (Sprint 48.2): no saved card, a decline, or the bank wants a check. */
class SrePaymentNeeded extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly SrePayment $payment, public readonly string $package, public readonly string $address, public readonly string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Please pay for {$this->package} at {$this->address}")
            ->line("The socialrealestate.ai package {$this->package} for {$this->address} ($".number_format($this->payment->amount_cents / 100, 2).') could not be charged to a saved card'
                .($this->payment->last_error !== null ? ": {$this->payment->last_error}" : '.'))
            ->line('Pay with the link below. The package goes to socialrealestate.ai as soon as it is paid. If it isn\'t paid within 7 days, the order is cancelled.')
            ->action('Pay now', $this->url)
            ->line('socialrealestate.ai is the seller of this package and its name is on your card statement.');
    }
}
