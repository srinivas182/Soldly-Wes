<?php

namespace App\Domain\Inspection\Notifications;

use App\Domain\Inspection\InspectionTimes;
use App\Domain\Listing\Models\Inspection;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** After the inspection: who came, who didn't, and who to call first. */
class HostSummary extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $hot
     */
    public function __construct(public readonly Inspection $inspection, public readonly int $attended, public readonly int $noShows, public readonly array $hot, public readonly string $url) {}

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
            ->subject("{$this->attended} came to the inspection, ".InspectionTimes::label($this->inspection))
            ->line("{$this->attended} people came".($this->noShows > 0 ? " and {$this->noShows} booked but didn't come" : '').'. Each was sent a thank-you with a feedback form.');
        if ($this->hot !== []) {
            $mail->line('Call these buyers first (marked hot or came more than once): '.implode(', ', $this->hot).'.');
        }

        return $mail->action('See the attendees', $this->url);
    }
}
