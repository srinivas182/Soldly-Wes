<?php

namespace App\Domain\Inbox\Notifications;

use App\Domain\Inbox\InboxAccess;
use App\Domain\Inbox\Models\Conversation;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A buyer has waited longer than the response target. */
class BuyerWaiting extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Conversation $conversation, public readonly int $minutes) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = $this->conversation->contact?->displayName() ?? 'A buyer';
        $mail = (new MailMessage)
            ->subject("{$name} is waiting for an answer")
            ->line("{$name} has been waiting {$this->minutes} minutes for an answer about ".($this->conversation->subject ?? 'your listing').'.')
            ->line('Buyers who hear back quickly are much more likely to inspect.');

        return $notifiable instanceof User ? $mail->action('Answer now', InboxAccess::url($notifiable, $this->conversation)) : $mail;
    }
}
