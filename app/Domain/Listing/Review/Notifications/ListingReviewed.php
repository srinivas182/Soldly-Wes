<?php

namespace App\Domain\Listing\Review\Notifications;

use App\Domain\Listing\Review\ListingReview;
use App\Domain\Listing\Review\ReviewStatus;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the seller their listing was approved, or what to change. */
class ListingReviewed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly ListingReview $review) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $address = $this->review->listing->displayAddress();
        $url = rtrim((string) config('app.url'), '/').'/seller';

        if ($this->review->status === ReviewStatus::Approved) {
            $first = trim(strtok((string) ($notifiable->name ?? ''), ' ') ?: '');

            // Sprint 71.4: where it is live and the next three things to do.
            return (new MailMessage)
                ->subject("Your listing for {$address} is live")
                ->greeting($first !== '' ? "Hi {$first}," : 'Hello,')
                ->line("Your listing for {$address} is live. Buyers can see it now on ".Brand::name().', and the portals in your package show it as each one confirms.')
                ->line('Three things to do next:')
                ->line('1. Share it with friends, family and your social media.')
                ->line('2. Set an open home so buyers can book a time.')
                ->line('3. Print your QR sign for the front of the house.')
                ->action('See my sale', $url);
        }

        return (new MailMessage)
            ->subject("A few changes before {$address} goes live")
            ->line("We checked your listing for {$address}. Please make these changes, then submit it again:")
            ->line((string) $this->review->reason)
            ->action('Update my listing', $url);
    }
}
