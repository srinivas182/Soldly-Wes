<?php

namespace App\Domain\Ads\Notifications;

use App\Domain\Ads\AdCampaign;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** An agent wants to run an ad: a principal approves it before anything is spent (Sprint 33.8). */
class AdWaiting extends Notification
{
    use Queueable;

    public function __construct(public readonly AdCampaign $ad, public readonly User $by) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->by->name.' wants to run an ad')
            ->line($this->by->name.' made an ad: “'.($this->ad->creative['headline'] ?? '').'”, $'.number_format($this->ad->budget_cents / 100).' from '
                .$this->ad->starts_on->format('j M').' to '.$this->ad->ends_on->format('j M').'.')
            ->line('Nothing is spent until you approve it.')
            ->action('Check and approve', url('/agency/ads/'.$this->ad->id));
    }
}
