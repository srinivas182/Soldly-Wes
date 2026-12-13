<?php

namespace App\Domain\Leads\Notifications;

use App\Domain\Leads\Models\AppraisalMatch;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the owner when no agent has accepted within four business hours (Sprint 29.5). */
class AppraisalMatchNobodyYet extends Notification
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
            ->subject('No agent has accepted your appraisal request yet')
            ->greeting("Hi {$this->match->name},")
            ->line("No agent covering {$suburb} has accepted your request yet. It stays open for a week, and we'll email you when one does.")
            ->line('You can also pick agents yourself and ask them directly.')
            ->action('See agents near you', url('/agents?place='.rawurlencode($suburb)))
            ->salutation('The '.config('app.name').' team');
    }
}
