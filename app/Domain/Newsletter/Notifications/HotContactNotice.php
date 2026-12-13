<?php

namespace App\Domain\Newsletter\Notifications;

use App\Domain\Contact\Models\Contact;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A contact is showing a lot of interest: the agent hears about it (Sprint 33.5). */
class HotContactNotice extends Notification
{
    use Queueable;

    /** @param  list<string>  $reasons */
    public function __construct(public readonly Contact $contact, public readonly array $reasons) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail']; // mirrored in the bell by InAppNotifications
    }

    public function toMail(User $notifiable): MailMessage
    {
        $name = $this->contact->displayName();

        return (new MailMessage)->subject("{$name} is showing interest")
            ->line("In the last 30 days {$name} ".$this->sentence().'.')
            ->line('Now is a good time to call.')
            ->action('Open their contact page', url('/agent/contacts/'.$this->contact->id));
    }

    private function sentence(): string
    {
        $r = $this->reasons;
        if (count($r) <= 1) {
            return $r[0] ?? 'has been active';
        }
        $last = array_pop($r);

        return implode(', ', $r).' and '.$last;
    }
}
