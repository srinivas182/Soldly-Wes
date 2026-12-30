<?php

namespace App\Domain\Seller\Notifications;

use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** HQ's copy of a buyer lead on a private listing (Sprint 70.8). The seller has the lead and replies to the buyer. */
class PrivateListingLeadCopy extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Enquiry $enquiry, public readonly Listing $listing) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $e = $this->enquiry;
        $address = $this->listing->displayAddress();

        return (new MailMessage)
            ->subject("Copy: new buyer lead on {$address}")
            ->greeting('A buyer is interested in a private listing')
            ->line("Home: {$address}")
            ->line('Buyer: '.trim((string) $e->name).($e->email ? " ({$e->email})" : '').($e->phone ? ", {$e->phone}" : ''))
            ->line('From: '.$e->source->label())
            ->line($e->message !== null && $e->message !== '' ? 'Message: '.$e->message : 'No message.')
            ->line('The seller has this lead in their inbox and replies to the buyer. If they do not reply, it shows on Buyer follow-up.')
            ->action('See this listing\'s leads', url('/admin/private-selling/live?q='.urlencode((string) $this->listing->street_name)))
            ->line('You get this copy because lead copies are on in '.Brand::name().' HQ → Private selling → Live listings.')
            ->line('Listing page: '.app(PublicListings::class)->absoluteUrl($this->listing));
    }
}
