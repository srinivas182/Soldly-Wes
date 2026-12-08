<?php

namespace App\Domain\Listing\Review\Notifications;

use App\Domain\Listing\Review\ListingReview;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A listing is waiting for approval (also used as the overdue reminder). */
class ListingSubmitted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly ListingReview $review, public readonly bool $overdue = false) {}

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
        $path = $this->review->agency_id === null ? '/admin/approvals' : '/agency/approvals';
        $flags = $this->review->failedChecks();

        return (new MailMessage)
            ->subject(($this->overdue ? 'Overdue: ' : 'To approve: ').$address)
            ->line($this->overdue
                ? "The listing for {$address} has been waiting more than one business day. The seller has been told to expect a reply within a day."
                : "A seller has submitted {$address} for approval.")
            ->line($flags === 0 ? 'All automatic checks passed.' : "{$flags} automatic ".($flags === 1 ? 'check needs' : 'checks need').' a look.')
            ->action('Review the listing', rtrim((string) config('app.url'), '/').$path);
    }
}
