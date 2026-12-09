<?php

namespace App\Domain\Marketplace\Notifications;

use App\Domain\Listing\Models\Listing;
use App\Domain\Marketplace\Models\SellerReport;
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
            ->line("Soldly: {$f['soldly_views']} views and {$f['soldly_enquiries']} enquiries.");
        foreach ($f['portals'] as $p) {
            $mail->line("{$p['portal']}: {$p['views']} views.");
        }
        if ($f['portals'] === []) {
            $mail->line('The portals don\'t share views with us for your listing yet, so these are Soldly\'s figures only.');
        }

        return $mail->line("Portal enquiries: {$f['portal_enquiries']}. Inspections: {$f['inspections']}, with {$f['attendees']} people through. New offers: {$f['offers']}.")
            ->line("Buyers looking for a home like yours: {$f['buyers']}.")
            ->line('Our suggestion: '.$this->report->suggestion)
            ->action('Open your dashboard', url('/seller'));
    }
}
