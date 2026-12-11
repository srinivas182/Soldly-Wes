<?php

namespace App\Domain\Agency\Notifications;

use App\Domain\Agency\Models\Agency;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the SoldSolo team a new agency has started a trial, so its licence can be checked. */
class NewAgencySignedUp extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Agency $agency) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $a = $this->agency;

        return (new MailMessage)
            ->subject("New agency trial: {$a->name}")
            ->line("{$a->name} has started a free trial.")
            ->line('ABN: '.($a->abn ?? 'not given').($a->abn_verified_at !== null ? ' (checked with the ABR)' : ' (not checked yet)'))
            ->line("Licence: {$a->licence_number} ({$a->licence_state})")
            ->action('Check the licence', rtrim((string) config('app.url'), '/').'/admin/agencies');
    }
}
