<?php

namespace App\Domain\Valuation\Notifications;

use App\Domain\Valuation\Models\PropertyTrack;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Double opt-in: monthly updates start only when the owner of the email address confirms.
 */
class ConfirmPropertyTrack extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @return list<string>
     */
    public function via(PropertyTrack $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(PropertyTrack $notifiable): MailMessage
    {
        $site = $notifiable->storefront->name ?? config('app.name');

        return (new MailMessage)
            ->subject("Confirm monthly price updates for {$notifiable->address_label}")
            ->greeting('One quick step')
            ->line("You asked {$site} to email you an updated price estimate for {$notifiable->address_label} once a month.")
            ->action('Yes, send me updates', TrackLinks::confirm($notifiable))
            ->line("If you didn't ask for this, ignore this email and nothing will be sent.");
    }
}
