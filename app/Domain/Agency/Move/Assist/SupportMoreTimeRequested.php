<?php

namespace App\Domain\Agency\Move\Assist;

use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Soldly's team asks for more time on an assisted move; the principal decides (Sprint 34.5). */
class SupportMoreTimeRequested extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly SupportGrant $grant, public readonly string $staffName) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(Brand::name().' would like a few more days on your move')
            ->line(strtok($this->staffName, ' ').' from '.Brand::name().'\'s support team is still working on your move. Their access ends on '
                .$this->grant->access_until->setTimezone('Australia/Sydney')->format('j M').'.')
            ->line('If you\'d like them to finish, give 7 more days from your move page. If not, do nothing and access ends then.')
            ->action('Open your move page', rtrim((string) config('app.url'), '/').'/agency/move');
    }
}
