<?php

namespace App\Domain\Listing\Coach\Notifications;

use App\Domain\Listing\Coach\Models\ListingCoachCheck;
use App\Domain\Listing\Models\Listing;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Monday's coach check for a seller in an agency-run private sale (Sprint 16.1). */
class CoachWeekly extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Listing $listing, public readonly ListingCoachCheck $check) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return CoachMail::lines((new MailMessage)->subject($this->check->headline.': '.$this->listing->displayAddress()), $this->check)
            ->action('See this week\'s check', url('/seller'));
    }
}
