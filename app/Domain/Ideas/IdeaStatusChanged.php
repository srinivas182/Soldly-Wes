<?php

namespace App\Domain\Ideas;

use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** An idea or problem someone follows has moved on (Sprint 35.1). Shown in-app too. */
class IdeaStatusChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Idea $idea) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $status = $this->idea->statuses()[$this->idea->status] ?? $this->idea->status;
        $line = match ($this->idea->status) {
            'planned' => 'We\'re going to build it.',
            'building' => 'We\'re building it now.',
            'shipped' => 'It\'s live for everyone.',
            'declined' => 'We\'re not going to build it: '.(string) $this->idea->status_note,
            'confirmed' => 'We\'ve found the problem and are fixing it.',
            'fixed' => 'It\'s fixed. Thanks for telling us.',
            'cant_reproduce' => 'We couldn\'t make it happen. If it happens again, tell us what you were doing.',
            'merged' => 'It\'s the same as another idea, so we\'ve joined them. Your vote moved across.',
            default => $status.'.',
        };

        return (new MailMessage)
            ->subject('"'.$this->idea->title.'": '.mb_strtolower($status))
            ->line('Something you follow on '.Brand::name().' has moved on: "'.$this->idea->title.'".')
            ->line($line)
            ->action('See the ideas', rtrim((string) config('app.url'), '/').'/ideas');
    }
}
