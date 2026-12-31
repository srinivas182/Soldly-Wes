<?php

declare(strict_types=1);

namespace App\Domain\Seller\Portals\Notifications;

use App\Domain\Billing\Models\Order;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** HQ approved the listing and confirmed the price of the extra portals the seller chose (Sprint 71.3). */
class ExtraPortalsToPay extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param list<string> $portals */
    public function __construct(public readonly Order $order, public readonly string $address, public readonly array $portals) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $amount = '$'.number_format($this->order->total_cents / 100, 2);
        $portals = $this->portals;
        $last = array_pop($portals);
        $names = $portals === [] ? (string) $last : implode(', ', $portals).' and '.$last;
        $first = trim(strtok((string) ($notifiable->name ?? ''), ' ') ?: '');

        return (new MailMessage)
            ->subject("{$this->address} is live. Add {$names} for {$amount}")
            ->greeting($first !== '' ? "Hi {$first}," : 'Hello,')
            ->line("Good news: we checked your listing for {$this->address} and it is now live on socialrealestate.ai and realestate.com.au.")
            ->line("You also asked for {$names}. We confirmed the price: {$amount}, including GST. Your home goes there as soon as it is paid.")
            ->action('Review and pay', url('/seller/orders/'.$this->order->public_id))
            ->line('Changed your mind? You don\'t have to pay: your listing stays live where it is.')
            ->salutation('The '.Brand::name().' team');
    }
}
