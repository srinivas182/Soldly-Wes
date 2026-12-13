<?php

namespace App\Domain\Agency\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/** The SRE feed, and its price, stop at the next billing date (Sprint 31.4). */
class SreFeedEnding extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Carbon $on, public readonly bool $lapsed) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $date = $this->on->copy()->setTimezone('Australia/Sydney')->format('j F Y');

        return (new MailMessage)
            ->subject("Your socialrealestate.ai feed ends on {$date}")
            ->greeting('Hi,')
            ->line($this->lapsed
                ? 'Your socialrealestate.ai account has lapsed, so your listings will stop going there.'
                : 'You turned off the socialrealestate.ai feed.')
            ->line("Your listings keep going to socialrealestate.ai until {$date}. From then your website moves to the standard price, without the feed.")
            ->action('See your billing', url('/agency/billing'))
            ->line('Changed your mind? Turn the feed back on before then and nothing changes.');
    }
}
