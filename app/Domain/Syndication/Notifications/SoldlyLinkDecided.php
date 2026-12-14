<?php

namespace App\Domain\Syndication\Notifications;

use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The Soldly team's answer on listing through Soldly's portal account (Sprint 32.2). */
class SoldlyLinkDecided extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $portal, public readonly string $decision, public readonly ?string $reason) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->action('Open Portals', url('/agency/portals'));

        return match ($this->decision) {
            'approved' => $mail->subject("You can list on {$this->portal} through ".Brand::name().'')
                ->line("Your listings now go to {$this->portal} through ".Brand::name()."'s account, with your agents' details on each ad."),
            'declined' => $mail->subject("Listing on {$this->portal} through ".Brand::name().'')
                ->line("We can't list your agency on {$this->portal} through ".Brand::name()."'s account yet.")
                ->line('Why: '.$this->reason)
                ->line('Your listings keep going through your own account.'),
            default => $mail->subject("Listing on {$this->portal} through ".Brand::name().' is paused')
                ->line("We've paused your listings going to {$this->portal} through ".Brand::name()."'s account.")
                ->line('Why: '.$this->reason)
                ->line('Listings move back to your own account if it is connected; otherwise they wait until this is sorted. Please contact us.'),
        };
    }
}
