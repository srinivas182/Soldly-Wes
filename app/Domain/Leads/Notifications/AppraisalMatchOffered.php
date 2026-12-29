<?php

namespace App\Domain\Leads\Notifications;

use App\Domain\Leads\AssistedLeadFees;
use App\Domain\Leads\Models\AppraisalMatch;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To each agent who covers the suburb (Sprint 29.5): no owner details until they accept. */
class AppraisalMatchOffered extends Notification
{
    use Queueable;

    public function __construct(public readonly AppraisalMatch $match) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** Sprint 70.1: paid leads go to one agency only. */
    private function rule(): string
    {
        $fees = app(AssistedLeadFees::class);

        return $fees->paid()
            ? 'The first agent to accept gets their details and the lead in their Pipeline, for a lead fee of '.$fees->label().' on your agency\'s next invoice. Nobody else gets the lead.'
            : 'The first '.AppraisalMatch::PLACES.' agents to accept get their details and the lead in their Pipeline.';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $suburb = $this->match->suburb->label();
        $what = trim(implode(', ', array_filter([$this->match->property_type !== null ? ucfirst($this->match->property_type) : null, $this->match->timing])));

        return (new MailMessage)
            ->subject("Appraisal request in {$suburb}")
            ->greeting('Hi,')
            ->line("An owner in {$suburb} wants a free appraisal".($what !== '' ? " ({$what})" : '').'.')
            ->line($this->rule())
            ->action('See the request', url('/agent/appraisal-requests'))
            ->salutation('The '.config('app.name').' team');
    }
}
