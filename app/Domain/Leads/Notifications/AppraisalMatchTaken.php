<?php

namespace App\Domain\Leads\Notifications;

use App\Domain\Leads\Models\AppraisalMatch;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the agents still waiting when another agent accepted first (Sprint 71.6). */
class AppraisalMatchTaken extends Notification
{
    use Queueable;

    public function __construct(public readonly AppraisalMatch $match) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $suburb = $this->match->suburb->label();

        return (new MailMessage)
            ->subject("The appraisal request in {$suburb} has been taken")
            ->greeting('Hi,')
            ->line("Another agent accepted the owner's appraisal request in {$suburb} first, so it is no longer open. Nothing is charged to your agency.")
            ->line('You can see your other requests any time.')
            ->action('See appraisal requests', url('/agent/appraisal-requests'))
            ->salutation('The '.config('app.name').' team');
    }
}
