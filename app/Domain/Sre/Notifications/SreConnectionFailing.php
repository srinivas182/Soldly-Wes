<?php

namespace App\Domain\Sre\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/** To super admins when listing updates to socialrealestate.ai keep failing (Sprint 29.8). */
class SreConnectionFailing extends Notification
{
    use Queueable;

    public function __construct(public readonly ?string $url, public readonly ?Carbon $since, public readonly bool $paused) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $since = $this->since?->setTimezone('Australia/Sydney')->format('j M g:ia');

        return (new MailMessage)
            ->subject('Listing updates to socialrealestate.ai are failing')
            ->greeting('Hi,')
            ->line($this->paused
                ? 'Sending to socialrealestate.ai has been paused after repeated failures, so new and changed listings are not reaching it.'
                : 'socialrealestate.ai has not accepted listing updates'.($since !== null ? " since {$since} (Sydney time)" : '').'. We keep retrying.')
            ->line($this->url !== null ? "Address: {$this->url}" : 'No webhook address is set up.')
            ->action('Open the socialrealestate.ai card', url('/admin/integrations/sre'))
            ->line('We send this at most once a day while the problem continues.');
    }
}
