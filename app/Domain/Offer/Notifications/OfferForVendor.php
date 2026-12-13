<?php

namespace App\Domain\Offer\Notifications;

use App\Domain\Listing\Models\Listing;
use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\OfferRoom;
use App\Domain\Offer\Offers;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The vendor of an agency listing: their secure offers link, or a new offer passed on to them. */
class OfferForVendor extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Listing $listing, public readonly string $token, public readonly ?Offer $offer) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $address = $this->listing->displayAddress();
        $url = url('/vendor-offers/'.$this->token);
        if ($this->offer === null) {
            return (new MailMessage)
                ->subject("Offers on {$address}")
                ->line('Your agent has set up '.Brand::name()." so you can see every offer on {$address} as it arrives.")
                ->action('See the offers', $url)
                ->line('Keep this link private: anyone with it can see the offers.');
        }
        $sealed = OfferRoom::sealed($this->listing);

        return (new MailMessage)
            ->subject("New offer on {$address}")
            ->line($sealed !== null ? 'A new offer has arrived. It is sealed until '.$sealed->copy()->setTimezone('Australia/Sydney')->format('j M, g:ia').'.' : 'A new offer has arrived: '.app(Offers::class)->summary($this->offer).'.')
            ->action('See all offers', $url)
            ->line('Nothing is binding until a contract is signed.');
    }
}
