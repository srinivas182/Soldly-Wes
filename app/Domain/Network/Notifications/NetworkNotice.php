<?php

namespace App\Domain\Network\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A plain email about network membership: applications, approvals, licences and payments (Sprint 18.1). */
class NetworkNotice extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  list<string>  $lines */
    public function __construct(public readonly string $kind, public readonly string $subject, public readonly array $lines, public readonly ?string $button = null, public readonly ?string $url = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->subject);
        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        return $this->button !== null && $this->url !== null ? $mail->action($this->button, $this->url) : $mail;
    }
}
