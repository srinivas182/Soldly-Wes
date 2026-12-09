<?php

namespace App\Domain\Campaigns\Notifications;

use App\Domain\Campaigns\Models\LetterboxOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A paid letterbox drop for the partner to print and deliver (Sprint 12.5). */
class LetterboxNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly LetterboxOrder $order, public readonly string $url) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $o = $this->order;

        return (new MailMessage)->subject('New letterbox drop: '.number_format($o->quantity).' '.($o->piece === 'postcard' ? 'A6 postcards' : 'DL flyers'))
            ->line('Quantity: '.number_format($o->quantity).'. Area: '.$o->area.'.')
            ->line('The print-ready file (with 3 mm bleed) and the delivery area are on the job page. Please skip letterboxes with a "No junk mail" sign.')
            ->line('Mark it printed, then delivered with photos as proof.')
            ->action('Open the job', $this->url);
    }
}
