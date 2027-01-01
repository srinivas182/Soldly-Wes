<?php

namespace App\Domain\PropertyCard\Notifications;

use App\Domain\PropertyCard\AgentCards;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sprint 72.8: the agent sends the card they started at the appraisal to the owner. */
class CardFromYourAgent extends Notification
{
    use Queueable;

    public function __construct(public readonly PropertyCard $card, public readonly string $agent, public readonly ?string $agency) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $first = trim(strtok((string) ($this->card->invite_name ?? ''), ' ') ?: '');
        $who = $this->agent.($this->agency !== null ? ' from '.$this->agency : '');

        return (new MailMessage)
            ->subject('Your Property Card for '.$this->card->shortAddress())
            ->greeting($first !== '' ? "Hi {$first}," : 'Hello,')
            ->line("{$who} started a Property Card for {$this->card->shortAddress()} with you at the appraisal: the rooms, their sizes, photos and appliances.")
            ->line('Sign in or create a free '.Brand::name().' account with this email, then press "Yes, this is my home". It becomes yours, and only you can open it after that.')
            ->line('Not your home? Press "No" and it is deleted. With no answer it is deleted after '.AgentCards::ANSWER_DAYS.' days.')
            ->action('Open my Property Card', url('/seller/property-card'));
    }
}
