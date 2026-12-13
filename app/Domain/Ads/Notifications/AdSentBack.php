<?php

namespace App\Domain\Ads\Notifications;

use App\Domain\Ads\AdCampaign;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The principal sent an ad back with a note (Sprint 33.8). */
class AdSentBack extends Notification
{
    use Queueable;

    public function __construct(public readonly AdCampaign $ad, public readonly string $reason) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Your ad needs changes')->line('“'.$this->reason.'”')->action('Change the ad', url('/agent/ads/'.$this->ad->id));
    }
}
