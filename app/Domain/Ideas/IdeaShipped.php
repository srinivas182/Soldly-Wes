<?php

namespace App\Domain\Ideas;

use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Something you asked for, voted for or followed is live (Sprint 35.1). Shown in-app too. */
class IdeaShipped extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Release $release) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Something you asked for is live: '.$this->release->title)
            ->line('Thanks for helping build '.Brand::name().'. Something you asked for, voted for or followed is now live for everyone:')
            ->line($this->release->title)
            ->line(Str::limit($this->release->body, 400))
            ->action('See what\'s new', rtrim((string) config('app.url'), '/').'/whats-new');
    }
}
