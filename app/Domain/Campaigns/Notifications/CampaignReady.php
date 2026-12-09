<?php

namespace App\Domain\Campaigns\Notifications;

use App\Domain\Campaigns\Models\Campaign;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A campaign is ready for the listing agent to check and approve (Sprint 12.5). */
class CampaignReady extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Campaign $campaign) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $listing = $this->campaign->listing;
        $address = $listing !== null ? $listing->displayAddress() : 'your listing';

        return (new MailMessage)->subject("{$this->campaign->label()} campaign ready: {$address}")
            ->line("Your {$this->campaign->label()} campaign for {$address} is ready: the social post, the email and the letterbox pieces.")
            ->line('Check the words and approve it, and it goes out at the agency\'s send time.')
            ->action('Check and approve', url('/agent/campaigns/'.$this->campaign->id));
    }
}
