<?php

namespace App\Domain\Inspection\Notifications;

use App\Domain\Inspection\Models\InspectionAttendance;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Same-day thank-you after an inspection, with the listing and a two-minute feedback form. */
class AttendeeThanks extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly InspectionAttendance $attendance, public readonly string $address, public readonly ?string $listingUrl) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("Thanks for inspecting {$this->address}")
            ->line("Thanks for coming to see {$this->address} today.")
            ->line('What did you think? Two quick questions help the seller, and you can ask for the contract there too.')
            ->action('Share your thoughts', url('/inspection-feedback/'.$this->attendance->feedback_token));

        return $this->listingUrl !== null ? $mail->line('Photos and details: '.$this->listingUrl) : $mail;
    }
}
