<?php

namespace App\Domain\Agency\Notifications;

use App\Domain\Agency\Models\AgencySubscription;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent 7, 3 and 1 days before a card-free trial ends. */
class TrialEndingSoon extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly AgencySubscription $subscription, public readonly int $daysLeft) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $days = $this->daysLeft === 1 ? '1 day' : "{$this->daysLeft} days";
        $plan = $this->subscription->plan;

        return (new MailMessage)
            ->subject('Your '.Brand::name()." trial ends in {$days}")
            ->line('Your free trial of '.Brand::name()." {$plan->name} ends in {$days}.")
            ->line('Add a card to keep your storefront taking new sellers. Everything you have set up stays exactly as it is.')
            ->action('Add a card', rtrim((string) config('app.url'), '/').'/agency/billing')
            ->line('No card, no charge. If you do nothing, your storefront pauses: live listings stay live and new ones wait until you subscribe.');
    }
}
