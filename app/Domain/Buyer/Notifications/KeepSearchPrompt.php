<?php

namespace App\Domain\Buyer\Notifications;

use App\Domain\Buyer\Models\BuyerSearch;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "Still looking?": a search nobody has opened for a year asks before it stops. */
class KeepSearchPrompt extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly BuyerSearch $search) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $base = AlertMail::base($this->search);
        $days = (int) config('buyers.alerts.keep_grace_days', 30);

        return AlertMail::footer((new MailMessage)
            ->subject('Still looking? Keep your home alert')
            ->line("You haven't opened your alert \"{$this->search->label()}\" for a year.")
            ->line("If you're still looking, keep it. If we don't hear from you, it stops in {$days} days.")
            ->action('Keep my alert', "{$base}/buyer-alerts/{$this->search->token}/keep"), $this->search);
    }
}
