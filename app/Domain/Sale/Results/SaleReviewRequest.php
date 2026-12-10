<?php

namespace App\Domain\Sale\Results;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Asks a seller or buyer to review a settled sale (Sprint 17.2). */
class SaleReviewRequest extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly SaleReview $review, public readonly string $url, public readonly bool $reminder = false) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = SaleReviews::subject($this->review);
        $address = $this->review->listing?->displayAddress() ?? 'the home';
        $what = $this->review->role === 'buyer' ? "buying {$address}" : "selling {$address}";

        return (new MailMessage)->subject(($this->reminder ? 'A reminder: ' : '')."How did {$subject} do?")
            ->greeting('Hello '.(explode(' ', trim($this->review->name))[0] ?: 'there').',')
            ->line("Congratulations on {$what}. Would you rate your experience with {$subject}? It takes a minute.")
            ->line('Your review is marked as a verified sale and shows with your first name and initial. Honest reviews, good or bad, help the next person.')
            ->action('Write a review', $this->url);
    }
}
