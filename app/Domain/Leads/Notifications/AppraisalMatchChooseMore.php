<?php

namespace App\Domain\Leads\Notifications;

use App\Domain\Leads\Models\AppraisalMatch;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/** To the owner when none of the agents they chose has accepted in time (Sprint 71.6): choose more. */
class AppraisalMatchChooseMore extends Notification
{
    use Queueable;

    public function __construct(public readonly AppraisalMatch $match) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public static function url(AppraisalMatch $match): string
    {
        return URL::temporarySignedRoute('main.appraisal.more', $match->closes_at, ['match' => $match->id]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $suburb = $this->match->suburb->label();

        return (new MailMessage)
            ->subject('Choose more agents for your appraisal')
            ->greeting("Hi {$this->match->name},")
            ->line("None of the agents you chose in {$suburb} has accepted your request yet.")
            ->line('Choose a few more local agents and we will send it to them too. Only the agents you choose see your request.')
            ->action('Choose more agents', self::url($this->match))
            ->salutation('The '.config('app.name').' team');
    }
}
