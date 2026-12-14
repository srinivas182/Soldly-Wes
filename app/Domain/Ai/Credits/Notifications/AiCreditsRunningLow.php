<?php

namespace App\Domain\Ai\Credits\Notifications;

use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The agency has used 80% of its AI credits, or all of them (Sprint 39.1). */
class AiCreditsRunningLow extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $level, public readonly int $left) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->greeting('Hi,');

        return ($this->level === 100
            ? $mail->subject('Your '.Brand::name().' AI credits have run out')
                ->line('Your agency has used all its AI credits for this month.')
                ->line('Your website bot is still taking visitors’ details for a call back, but it can’t answer questions or book times until you top up or the credits renew on the 1st.')
            : $mail->subject('You’ve used 80% of your '.Brand::name().' AI credits')
                ->line("Your agency has {$this->left} AI credits left this month."))
            ->action('See your AI credits', url('/agency/ai-credits'))
            ->line('Bought credits never expire.');
    }
}
