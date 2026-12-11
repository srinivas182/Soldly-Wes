<?php

namespace App\Domain\Agency\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The SoldSolo team has checked the agency licence; portal publishing is switched on. */
class LicenceVerified extends Notification implements ShouldQueue
{
    use Queueable;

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
            ->subject('Your licence is verified')
            ->line('We have checked your agency licence. Your listings can now go to the property portals.')
            ->action('Open your back office', rtrim((string) config('app.url'), '/').'/agency');
    }
}
