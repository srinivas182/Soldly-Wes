<?php

namespace App\Domain\Buyer\Notifications;

use App\Domain\Buyer\Models\BuyerSearch;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Double opt-in for buyer alerts: nothing is sent, and the buyer is not counted, until they
 * confirm.
 */
class ConfirmBuyerAlert extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly BuyerSearch $search, public readonly string $suburbs) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $base = rtrim($this->search->storefront?->url() ?? (string) config('app.url'), '/');

        return (new MailMessage)
            ->subject('Confirm your home alerts')
            ->line("You asked for alerts about homes for sale in {$this->suburbs}.")
            ->action('Yes, send me alerts', $base.'/buyer-alerts/'.$this->search->token.'/confirm')
            ->line("If you didn't ask for this, ignore this email and nothing will be sent.")
            ->line('Stop these alerts at any time: '.$base.'/buyer-alerts/'.$this->search->token.'/stop');
    }
}
