<?php

namespace App\Domain\Performance\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The Monday coach (Sprint 33.7): what went well, what slipped, and three people to call. */
class WeeklyCoach extends Notification
{
    use Queueable;

    /**
     * @param  list<string>  $well
     * @param  list<string>  $slipped
     * @param  list<array{name: string, why: string, url: string}>  $call
     */
    public function __construct(public readonly array $well, public readonly array $slipped, public readonly array $call) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject('Your week ahead')
            ->line($this->well !== [] ? 'Last week went well: '.implode('; ', $this->well).'.' : 'A fresh week. Here’s where to start.');
        if ($this->slipped !== []) {
            $mail->line('Behind for the month: '.implode('; ', $this->slipped).'.');
        }
        foreach ($this->call as $i => $c) {
            $mail->line(($i + 1).'. '.$c['name'].': '.$c['why']);
        }

        return $mail->action('See your scorecard', url('/agent/scorecard'));
    }
}
