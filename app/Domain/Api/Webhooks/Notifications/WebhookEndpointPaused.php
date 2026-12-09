<?php

namespace App\Domain\Api\Webhooks\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WebhookEndpointPaused extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $partner, public readonly string $url) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("We paused webhooks to {$this->partner}")
            ->line("For three days, {$this->partner} has not accepted the listing updates we send to {$this->url}.")
            ->line('We have stopped sending so nothing piles up. Once the partner has fixed it, switch the webhook back on and we will send what they missed.')
            ->action('Open Partners and API', rtrim((string) config('app.url'), '/').'/agency/api');
    }
}
