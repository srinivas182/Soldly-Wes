<?php

namespace App\Domain\Ai\Bot\Notifications;

use App\Domain\Ai\Bot\DemoCalendar;
use App\Domain\Ai\Bot\Models\DemoBooking;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A demo was booked: the visitor's confirmation with a calendar invite, or HQ's notice (Sprint 39.2). */
class DemoBooked extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly DemoBooking $booking, public readonly bool $forVisitor) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $b = $this->booking;
        $when = $b->starts_at->copy()->setTimezone(DemoCalendar::TZ)->format('l j F, g:ia').' Sydney time';
        $mail = (new MailMessage)->attachData(app(DemoCalendar::class)->ics($b), 'demo.ics', ['mime' => 'text/calendar']);

        if ($this->forVisitor) {
            return $mail->subject('Your '.Brand::name().' demo: '.$when)
                ->greeting('Hi '.explode(' ', $b->name)[0].',')
                ->line("Your demo is booked for {$when}. The calendar invite is attached.")
                ->line('We’ll show you the agency back office, your branded private-sale site and auto-publishing to socialrealestate.ai, realestate.com.au and Domain.')
                ->line('Need another time? Reply to this email.');
        }

        return $mail->subject('Demo booked: '.$b->name.($b->agency_name ? ' ('.$b->agency_name.')' : '').', '.$when)
            ->line("{$b->name} booked a demo for {$when}.")
            ->line('Email: '.$b->email.($b->phone ? ' · Phone: '.$b->phone : ''))
            ->line($b->notes ? 'From the chat: '.$b->notes : 'Booked from the website.')
            ->action('Open enquiries', url('/admin/enquiries'));
    }
}
