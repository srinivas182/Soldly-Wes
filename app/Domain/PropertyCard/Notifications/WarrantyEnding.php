<?php

namespace App\Domain\PropertyCard\Notifications;

use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardThing;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** 30 days before an appliance's warranty ends (Sprint 72.7), once. */
class WarrantyEnding extends Notification
{
    use Queueable;

    public function __construct(public readonly PropertyCard $card, public readonly PropertyCardThing $thing) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $first = trim(strtok((string) ($notifiable->name ?? ''), ' ') ?: '');
        $what = trim($this->thing->name.($this->thing->brand !== null ? ' ('.$this->thing->brand.')' : ''));

        return (new MailMessage)
            ->subject("The warranty on your {$this->thing->name} ends soon")
            ->greeting($first !== '' ? "Hi {$first}," : 'Hello,')
            ->line("The warranty on your {$what} at {$this->card->shortAddress()} ends on {$this->thing->warranty_until?->format('j F Y')}.")
            ->line('If something isn\'t working as it should, now is the time to ask the maker or the shop.')
            ->action('Open my Property Card', url('/seller/property-card/'.$this->card->id));
    }
}
