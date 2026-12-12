<?php

namespace App\Domain\Identity\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A beta tester's account is ready: what they test and a link to choose a password (Sprint 27.1). */
class BetaInvitation extends Notification
{
    use Queueable;

    public function __construct(public readonly string $url, public readonly string $tests, public readonly string $agency) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $site = (string) config('app.name');

        return (new MailMessage)
            ->subject("Your {$site} beta test account")
            ->greeting('Hi,')
            ->line("Your {$site} beta test account is ready. You are testing as: {$this->tests}.")
            ->line("The test agency is {$this->agency}. Payments are test payments: use the card 4242 4242 4242 4242 with any future date and any CVC.")
            ->action('Choose your password', $this->url)
            ->line('The button works once, for 60 minutes. If it has run out, use "Forgot password?" on the sign-in page.')
            ->line('Use the Feedback button (bottom right) for anything that looks wrong.')
            ->salutation("The {$site} team");
    }
}
