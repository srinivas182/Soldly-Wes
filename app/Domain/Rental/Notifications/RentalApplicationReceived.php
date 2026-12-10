<?php

namespace App\Domain\Rental\Notifications;

use App\Domain\Rental\Models\RentalApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A new rental application, to whoever looks after the listing (Sprint 17.3). */
class RentalApplicationReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly RentalApplication $application) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $listing = $this->application->listing;
        $area = $listing?->seller_id !== null ? 'seller' : 'agency';
        $s = $this->application->snapshot;
        $people = count((array) ($s['adults'] ?? [])) + (int) ($s['children'] ?? 0);

        return (new MailMessage)->subject('New rental application: '.($listing?->displayAddress() ?? 'your rental'))
            ->line(($s['name'] ?? 'Someone').' has applied'.($people > 0 ? " for a household of {$people}" : '').'.')
            ->line($this->application->id_verified ? 'Their ID is verified.' : 'Their ID is not verified yet.')
            ->action('See the application', url("/{$area}/listings/{$listing?->public_id}/applications"));
    }
}
