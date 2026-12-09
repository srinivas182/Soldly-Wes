<?php

namespace App\Domain\Marketplace\Notifications;

use App\Domain\Marketplace\Models\HelpTask;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A plain update about Get Help (a task, or a move to full service), to the seller or to the agency. */
class HelpTaskNotice extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $lines
     */
    public function __construct(public readonly ?HelpTask $task, public readonly string $subject, public readonly array $lines, public readonly string $url, public readonly string $button = 'Open') {}

    /**
     * @return list<string>
     */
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

        return $mail->action($this->button, $this->url);
    }
}
