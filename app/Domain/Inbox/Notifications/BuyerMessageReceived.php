<?php

namespace App\Domain\Inbox\Notifications;

use App\Domain\Inbox\InboxAccess;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\Message;
use App\Domain\Leads\Models\LeadAssignment;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A buyer wrote again. Replying to this email answers them through SoldSolo. */
class BuyerMessageReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Conversation $conversation, public readonly Message $message) {}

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
            ->subject("{$name} replied about ".($this->conversation->subject ?? 'your listing'))
            ->line("{$name} wrote:")
            ->line(mb_strimwidth($this->message->body, 0, 1500, '…'));
        foreach (LeadAssignment::replyByLines($this->conversation->id, $notifiable) as $line) {
            $mail->line($line);
        }
        if (($reply = $this->conversation->replyAddress()) !== null) {
            $mail->replyTo($reply)->line('Reply to this email to answer them. Your own email address is not shown to the buyer.');
        }

        return $notifiable instanceof User
            ? $mail->action('Open the conversation', InboxAccess::url($notifiable, $this->conversation))
            : $mail;
    }
}
