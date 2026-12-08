<?php

namespace App\Domain\Listing\Review\Notifications;

use App\Domain\Listing\Review\ListingReview;
use App\Domain\Listing\Review\ReviewStatus;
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
            return (new MailMessage)
                ->subject("Your listing for {$address} is live")
                ->line("Good news: your listing for {$address} has been approved and is now live.")
                ->action('See my sale', $url);
        }

        return (new MailMessage)
            ->subject("A few changes before {$address} goes live")
            ->line("We checked your listing for {$address}. Please make these changes, then submit it again:")
            ->line((string) $this->review->reason)
            ->action('Update my listing', $url);
    }
}
