<?php

namespace App\Domain\Inspection\Notifications;

use App\Domain\Inspection\InspectionTimes;
use App\Domain\Inspection\Models\InspectionBooking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingConfirmed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly InspectionBooking $booking) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $inspection = $this->booking->inspection;
        $listing = $inspection?->listing;
        $when = $inspection !== null ? InspectionTimes::label($inspection) : '';

        return (new MailMessage)
            ->subject("You're booked: {$when}")
            ->line("You're booked to inspect ".InspectionTimes::where($listing).", {$when}.")
            ->line('We will remind you the day before and two hours before.')
            ->action('Add to your calendar', url('/inspection-bookings/'.$this->booking->token.'.ics'))
            ->line('Can no longer make it? Cancel here so someone else can have your place: '.url('/inspection-bookings/'.$this->booking->token));
    }
}
