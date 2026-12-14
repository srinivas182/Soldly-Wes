<?php

namespace App\Domain\Ideas;

use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Thanks for an idea that shipped or a problem we confirmed, with the credits earned (Sprint 35.2). */
class RewardEarned extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Idea $idea, public readonly int $credits, public readonly bool $askShoutout) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Thank you for helping build '.Brand::name())
            ->line($this->idea->kind === 'idea' ? 'Your idea "'.$this->idea->title.'" is now live for everyone.' : 'We confirmed the problem you told us about: "'.$this->idea->title.'".');
        if ($this->credits > 0) {
            $mail->line("We've added {$this->credits} AI credits to your account. They pay for AI use beyond your monthly allowance and last 12 months.");
        }
        if ($this->askShoutout) {
            $mail->line('Can we thank you publicly on our social media? You\'ll see the exact post first, and nothing is posted unless you say yes.');
        }

        return $mail->action($this->askShoutout ? 'See the post and answer' : 'See your credits', rtrim((string) config('app.url'), '/').'/ideas');
    }
}
