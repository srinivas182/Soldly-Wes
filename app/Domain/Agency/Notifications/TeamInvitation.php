<?php

namespace App\Domain\Agency\Notifications;

use App\Domain\Agency\Models\AgencyInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Invitation to join an agency team on SoldSolo. The plain token only exists in this email. */
class TeamInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly AgencyInvitation $invitation, public readonly string $token) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $agency = $this->invitation->agency->name;
        $inviter = $this->invitation->inviter?->name;

        return (new MailMessage)
            ->subject("Join {$agency} on SoldSolo")
            ->line(($inviter !== null ? "{$inviter} has" : 'You have been')." invited you to join {$agency} on SoldSolo as {$this->invitation->role->label()}.")
            ->action('Accept the invitation', rtrim((string) config('app.url'), '/').'/invitations/'.$this->token)
            ->line('This link works for 7 days. If you were not expecting it, you can ignore this email.');
    }
}
