<?php

namespace App\Domain\Marketplace\Notifications;

use App\Domain\Listing\Coach\Models\ListingCoachCheck;
use App\Domain\Listing\Coach\Notifications\CoachMail;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketplace\Models\SellerReport;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The Monday email: last week for the seller's listing, in plain numbers, with one suggestion. */
class SellerWeeklyReport extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Listing $listing, public readonly SellerReport $report) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $f = $this->report->figures;
        $mail = (new MailMessage)->subject('Your week: '.$this->listing->displayAddress())
            ->line('Here is how '.$this->listing->displayAddress().' went last week.')
            ->line(''.Brand::name().": {$f['soldly_views']} views and {$f['soldly_enquiries']} enquiries.");
        foreach ($f['portals'] as $p) {
            $mail->line("{$p['portal']}: {$p['views']} views.");
        }
        if ($f['portals'] === []) {
            $mail->line('The portals don\'t share views with us for your listing yet, so these are '.Brand::name().'\'s figures only.');
        }

        $mail->line("Portal enquiries: {$f['portal_enquiries']}. Inspections: {$f['inspections']}, with {$f['attendees']} people through. New offers: {$f['offers']}.")
            ->line("Buyers looking for a home like yours: {$f['buyers']}.");
        // The price and speed coach (Sprint 16.1) replaces the general suggestion once it has run.
        $check = ListingCoachCheck::query()->where('listing_id', $this->listing->id)->latest('week_starting')->first();
        if ($check !== null && $check->week_starting->gte($this->report->week_starting)) {
            CoachMail::lines($mail, $check);
        } else {
            $mail->line('Our suggestion: '.$this->report->suggestion);
        }

        return $mail->action('Open your dashboard', url('/seller'));
    }
}
