<?php

namespace App\Domain\Voice\Notifications;

use App\Domain\Listing\Models\Listing;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sprint 73.3: to the private seller when their listing's own number is ready (no code for buyers any more). */
class OwnNumberReady extends Notification
{
    use Queueable;

    public function __construct(public readonly Listing $listing, public readonly string $number) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $first = trim(strtok((string) ($notifiable->name ?? ''), ' ') ?: '');

        return (new MailMessage)
            ->subject('Your own number for '.$this->listing->displayAddress().' is ready')
            ->greeting($first !== '' ? "Hi {$first}," : 'Hello,')
            ->line("Buyers now call and text {$this->number} about your home, with no code to key in. Your listing shows the new number.")
            ->line('Buyers who already called or texted the shared number with your code still reach you there.')
            ->action('See your listing', url('/seller'));
    }
}
