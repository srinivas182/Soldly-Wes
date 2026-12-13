<?php

namespace App\Domain\Marketplace\Notifications;

use App\Domain\Brand\BrandedMail;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketplace\Models\SellerReport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The agency's weekly report to the vendors, with the agent's note and the live page link. */
class VendorWeeklyReport extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Listing $listing, public readonly SellerReport $report, public readonly string $name, public readonly string $url) {}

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
        $agency = $this->listing->agency->name ?? 'Your agency';
        $agent = $this->listing->leadAgent->name ?? $agency;
        $mail = BrandedMail::for($this->listing->agency, $this->listing->office_id)->subject("{$agency}: your week at {$this->listing->displayAddress()}")
            ->greeting('Hi '.(strtok($this->name, ' ') ?: 'there').',');
        if ($this->report->agent_note !== null) {
            $mail->line($this->report->agent_note);
        }
        $mail->line("Views on our website: {$f['soldly_views']}.");
        foreach ($f['portals'] as $p) {
            $mail->line("Views on {$p['portal']}: {$p['views']}.");
        }
        if ($f['portals'] === []) {
            $mail->line('The portals haven\'t shared their figures with us this week.');
        }

        return $mail->line('Enquiries: '.($f['soldly_enquiries'] + $f['portal_enquiries'])."; inspections: {$f['inspections']}, with {$f['attendees']} people through; new offers: {$f['offers']}.")
            ->line("Buyers looking for a home like yours: {$f['buyers']}.")
            ->when(($f['campaign_reach'] ?? 0) > 0 || ($f['campaign_emails'] ?? 0) > 0, fn (MailMessage $m) => $m->line(
                'Our campaign for your home reached '.number_format((int) ($f['campaign_reach'] ?? 0)).' people on social media and was emailed to '.number_format((int) ($f['campaign_emails'] ?? 0)).' people on our database.'))
            ->when(($f['ad_reach'] ?? 0) > 0, fn (MailMessage $m) => $m->line(
                'Paid ads for your home have reached '.number_format((int) ($f['ad_reach'] ?? 0)).' people, with '.number_format((int) ($f['ad_clicks'] ?? 0)).' clicks and '.number_format((int) ($f['ad_enquiries'] ?? 0)).' enquiries so far.'))
            ->action('See everything on your page', $this->url)
            ->salutation("{$agent}, {$agency}");
    }
}
