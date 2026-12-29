<?php

namespace App\Domain\Leads\Notifications;

use App\Domain\Leads\Models\AppraisalMatch;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sprint 70.2: the home owner used their free switch, so this agent no longer looks after them. */
class SellerChoseAnotherAgent extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly AppraisalMatch $match, public readonly bool $credited) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("{$this->match->name} has chosen another agent")
            ->greeting('Hi,')
            ->line("{$this->match->name} ({$this->match->address}) has chosen to work with another agent. Please don't contact them about this request again.");
        if ($this->credited) {
            $mail->line('The lead fee has been credited to your agency, so you pay nothing for this lead.');
        }

        return $mail
            ->line('The lead stays in your Pipeline for your records.')
            ->salutation('The '.config('app.name').' team');
    }
}
