<?php

namespace App\Domain\Sale\Results;

use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the agency's principals about a new verified review so they can reply (Sprint 17.2). */
class SaleReviewPosted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly SaleReview $review) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject("New {$this->review->rating}-star review from a ".($this->review->role === 'buyer' ? 'buyer' : 'seller'))
            ->line('A verified review has been posted for '.($this->review->listing?->displayAddress() ?? 'a sale').'.')
            ->line('You can reply publicly. If it breaks the review rules, you can report it, and '.Brand::name().' will look at it. Reviews are never hidden just for being negative.')
            ->action('See your reviews', url('/agency/reviews'));
    }
}
