<?php

namespace App\Domain\PropertyCard\Notifications;

use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardThing;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Once a year (Sprint 72.7): "Is your Property Card still right?", with warranties that end soon. */
class PropertyCardCheck extends Notification
{
    use Queueable;

    /** @param list<PropertyCardThing> $ending */
    public function __construct(public readonly PropertyCard $card, public readonly array $ending = []) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $first = trim(strtok((string) ($notifiable->name ?? ''), ' ') ?: '');
        $mail = (new MailMessage)
            ->subject('Is your Property Card still right?')
            ->greeting($first !== '' ? "Hi {$first}," : 'Hello,')
            ->line('It\'s a year since your Property Card for '.$this->card->shortAddress().' changed. A new appliance, fresh paint or a new floor? Add it while you remember.');
        if ($this->ending !== []) {
            $mail->line('Warranties that end in the next two months:');
            foreach ($this->ending as $thing) {
                $mail->line('• '.$thing->name.($thing->brand !== null ? ' ('.$thing->brand.')' : '').': '.$thing->warranty_until?->format('j F Y'));
            }
        }

        return $mail->action('Open my Property Card', url('/seller/property-card/'.$this->card->id))
            ->line('Only you can open your card.');
    }
}
