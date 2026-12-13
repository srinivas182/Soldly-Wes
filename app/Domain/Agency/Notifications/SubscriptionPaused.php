<?php

namespace App\Domain\Agency\Notifications;

use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The trial ended without a card, or the payment grace period ran out. */
class SubscriptionPaused extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly bool $afterTrial) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your '.Brand::name().' storefront is paused')
            ->line($this->afterTrial ? 'Your free trial has ended.' : 'We could not take payment for your subscription.')
            ->line('Your storefront is paused. Listings already live stay live, and nothing you set up is lost. New listings wait until you subscribe.')
            ->action('Restart my subscription', rtrim((string) config('app.url'), '/').'/agency/billing');
    }
}
