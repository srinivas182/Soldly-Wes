<?php

namespace App\Domain\Seller\Notifications;

use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sprint 69.7: a private seller has buyers who asked about their home a day ago and haven't had a reply. A service
 * message about their own listing, so it is sent whatever their marketing choice; each enquiry is mentioned once.
 */
class BuyersWaiting extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array<int, array{name: string, address: string}> $buyers */
    public function __construct(public readonly array $buyers) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = count($this->buyers);
        $mail = (new MailMessage)
            ->subject($count === 1 ? 'A buyer is waiting for your reply' : "{$count} buyers are waiting for your reply")
            ->line($count === 1
                ? 'A buyer asked about your home more than a day ago and is still waiting to hear back:'
                : "{$count} buyers asked about your home more than a day ago and are still waiting to hear back:");
        foreach ($this->buyers as $b) {
            $mail->line("- {$b['name']}, about {$b['address']}");
        }

        return $mail
            ->line('A quick reply keeps buyers interested. You can answer from your inbox in a minute.')
            ->action('Reply to buyers', rtrim((string) config('app.url'), '/').'/seller/inbox')
            ->line('Need a hand? Reply to this email and the '.Brand::name().' team will help.');
    }
}
