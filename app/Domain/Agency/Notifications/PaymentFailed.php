<?php

namespace App\Domain\Agency\Notifications;

use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/** A subscription payment failed. Stripe retries automatically; we explain the grace period. */
class PaymentFailed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Carbon $graceEndsAt) {}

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
            ->subject('We could not take your '.Brand::name().' payment')
            ->line('Your latest '.Brand::name().' payment did not go through. We will try again automatically over the next few days.')
            ->line('Please check your card details. Your storefront keeps working as normal until '.$this->graceEndsAt->timezone('Australia/Sydney')->format('j F Y').'.')
            ->action('Update my card', rtrim((string) config('app.url'), '/').'/agency/billing');
    }
}
