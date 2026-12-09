<?php

namespace App\Domain\Buyer\Notifications;

use App\Domain\Buyer\Models\BriefReply;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The buyer is interested in the off-market home a seller or agency offered: here are their details. */
class BriefReplyAccepted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly BriefReply $reply, public readonly ?string $phone) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $buyer = $this->reply->brief->user;
        $mail = (new MailMessage)
            ->subject('A buyer is interested in your home')
            ->line('The buyer whose brief you answered would like to hear more: '.$this->reply->brief->summary())
            ->line("Name: {$buyer->name}")
            ->line("Email: {$buyer->email}");
        if ($this->phone !== null && $this->phone !== '') {
            $mail->line("Phone: {$this->phone}");
        }

        return $mail->line('They chose to share these details with you. Please use them only about this home.');
    }
}
