<?php

namespace App\Domain\Listing\Coach\Notifications;

use App\Domain\Listing\Coach\Models\ListingCoachCheck;
use App\Domain\Listing\Models\Listing;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Day 21 or 35 with no offers and fewer enquiries: act before the listing goes stale (Sprint 16.1). */
class StaleListingAlert extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Listing $listing, public readonly ListingCoachCheck $check, public readonly int $days) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject("Day {$this->days}: let's keep {$this->listing->displayAddress()} moving")
            ->line("{$this->listing->displayAddress()} has been on the market {$this->days} days with no offers, and enquiries have slowed. Homes that sit too long start to look overpriced, so this is the time to act.");

        return CoachMail::lines($mail, $this->check)->action('See what to do', url($this->listing->seller_id !== null ? '/seller' : '/agent/listings'));
    }
}
