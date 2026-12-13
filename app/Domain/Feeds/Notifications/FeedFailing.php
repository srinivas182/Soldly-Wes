<?php

namespace App\Domain\Feeds\Notifications;

use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A scheduled feed failed three times in a row (Sprint 13.3). */
class FeedFailing extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $feed, public readonly string $reason) {}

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
            ->subject("Your {$this->feed} feed isn't getting through")
            ->line("The last three runs of your {$this->feed} feed failed. The latest reason: {$this->reason}")
            ->line(Brand::name().' keeps trying on its schedule. Check the server details, or ask the people who run the receiving system.')
            ->action('See the feed', url('/agency/feeds'));
    }
}
