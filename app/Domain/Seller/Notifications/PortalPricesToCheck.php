<?php

namespace App\Domain\Seller\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sprint 75.3: the monthly reminder to check the extra portal prices sellers pay. */
class PortalPricesToCheck extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param list<string> $lines one line per portal: its name and when its prices were last checked */
    public function __construct(public readonly array $lines, public readonly int $waiting) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject('Time to check the extra portal prices')
            ->line('Sellers pay these prices for the extra portals, so please check they are still right. Upload a new rate card, or press "Check latest prices with AI".');
        foreach ($this->lines as $line) {
            $mail->line($line);
        }
        if ($this->waiting > 0) {
            $mail->line($this->waiting === 1 ? 'One AI suggestion is waiting for you.' : "{$this->waiting} AI suggestions are waiting for you.");
        }

        return $mail->action('Open portal prices', url('/admin/private-selling/portals'));
    }
}
