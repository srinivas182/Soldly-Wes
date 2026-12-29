<?php

namespace App\Domain\Leads\Notifications;

use App\Domain\Agency\Models\Agency;
use App\Domain\Leads\Models\AppraisalMatch;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the owner, each time an agent accepts their request (Sprint 29.5). */
class AppraisalMatchAccepted extends Notification
{
    use Queueable;

    public function __construct(public readonly AppraisalMatch $match, public readonly User $agent, public readonly Agency $agency) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $site = (string) config('app.name');

        return (new MailMessage)
            ->subject("{$this->agent->name} will contact you about your appraisal")
            ->greeting("Hi {$this->match->name},")
            ->line("{$this->agent->name} from {$this->agency->name} accepted your appraisal request for {$this->match->address} and will be in touch, usually within one business day.")
            ->line(AppraisalMatch::places() === 1
                ? "{$this->agent->name} is your agent for this request. Nobody else has your details."
                : "{$this->match->accepted_count} of ".AppraisalMatch::places().' agents have accepted so far. Only agents who accept get your details.')
            ->salutation("The {$site} team");
    }
}
