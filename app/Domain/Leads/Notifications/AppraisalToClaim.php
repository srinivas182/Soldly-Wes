<?php

namespace App\Domain\Leads\Notifications;

use App\Domain\Leads\Models\PipelineDeal;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To every agent at an agency that shares requests first to claim (Sprint 29.6). */
class AppraisalToClaim extends Notification
{
    use Queueable;

    public function __construct(public readonly PipelineDeal $deal) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $where = $this->deal->suburb?->label() ?? 'your area';

        return (new MailMessage)
            ->subject("Appraisal request to claim: {$where}")
            ->greeting('Hi,')
            ->line("An owner in {$where} asked your agency for a free appraisal. The first agent to claim it gets the lead.")
            ->line('If nobody claims it in time, your agency\'s lead rules choose an agent.')
            ->action('Claim it', url('/agent/appraisal-requests'))
            ->salutation('The '.config('app.name').' team');
    }
}
