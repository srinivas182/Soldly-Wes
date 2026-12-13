<?php

namespace App\Domain\Trust\Notifications;

use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** SoldSolo's trust team has acted on something reported (Sprint 17.6), in plain words with the reason. */
class TrustWarning extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $action, public readonly string $what, public readonly string $note) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject(match ($this->action) {
            'remove' => 'We have removed '.$this->what,
            'suspend' => 'We have paused '.$this->what,
            default => 'A warning about '.$this->what,
        });
        $mail->line(match ($this->action) {
            'remove' => Brand::name().'\'s trust team has removed '.$this->what.' after a report.',
            'suspend' => Brand::name().'\'s trust team has paused '.$this->what.' while a report is looked at.',
            default => Brand::name().'\'s trust team has looked at a report about '.$this->what.'.',
        })->line('What we found: '.$this->note);

        return $mail->line('If you think this is a mistake, reply to this email and tell us why. A person will look at it.');
    }
}
