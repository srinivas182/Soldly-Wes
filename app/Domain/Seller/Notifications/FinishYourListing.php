<?php

namespace App\Domain\Seller\Notifications;

use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * One reminder, a day after sign-up, for sellers who agreed to emails and have not touched
 * their draft listing since. Never sent twice.
 */
class FinishYourListing extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly ?Storefront $storefront, public readonly string $address) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $base = rtrim($this->storefront?->url() ?? (string) config('app.url'), '/');

        return (new MailMessage)
            ->subject("Your draft listing for {$this->address} is saved")
            ->line("Your draft listing for {$this->address} is waiting for you, with the details from your price estimate already filled in.")
            ->line('Next: add a few photos and the AI Listing Studio will write your listing.')
            ->action('Continue my listing', $base.'/seller')
            ->line("Not ready? That's fine. We won't send another reminder.")
            ->line('Stop tips and reminders: '.URL::signedRoute('email.unsubscribe', ['user' => $notifiable instanceof User ? $notifiable->id : 0]));
    }
}
