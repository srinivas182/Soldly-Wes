<?php

namespace App\Domain\Inspection\Notifications;

use App\Domain\Inspection\InspectionTimes;
use App\Domain\Inspection\Models\InspectionBooking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Reminders and changes for a booked buyer: reminder_day, reminder_soon, moved, cancelled, late. */
class InspectionUpdate extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly InspectionBooking $booking, public readonly string $kind, public readonly ?int $minutes = null) {}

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
        $where = InspectionTimes::where($inspection?->listing);
        $when = $inspection !== null ? InspectionTimes::label($inspection) : '';
        [$subject, $line] = self::text($this->kind, $where, $when, $this->minutes);
        $mail = (new MailMessage)->subject($subject)->line($line);

        return $this->kind === 'cancelled'
            ? $mail->line('Reply to your enquiry or ask for a private inspection if you would still like to see it.')
            : $mail->action('Add to your calendar', url('/inspection-bookings/'.$this->booking->token.'.ics'))->line('Can no longer make it? '.url('/inspection-bookings/'.$this->booking->token));
    }

    /**
     * @return array{0: string, 1: string}
     */
    public static function text(string $kind, string $where, string $when, ?int $minutes): array
    {
        return match ($kind) {
            'reminder_day' => ["Tomorrow: inspection {$when}", "A reminder that you're booked to inspect {$where}, {$when}."],
            'reminder_soon' => ["Soon: inspection {$when}", "See you soon at {$where}, {$when}."],
            'moved' => ["New time: {$when}", "The inspection of {$where} has moved to {$when}. You're still booked."],
            'late' => ["Running {$minutes} minutes late", "The inspection of {$where} ({$when}) will start about {$minutes} minutes late. Sorry for the wait."],
            default => ['Inspection cancelled', "The inspection of {$where}, {$when}, has been cancelled."],
        };
    }
}
