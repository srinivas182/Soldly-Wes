<?php

namespace App\Domain\Buyer\Notifications;

use App\Domain\Buyer\Models\AlertDelivery;
use App\Domain\Buyer\Models\BuyerSearch;
use App\Domain\Buyer\Push\WebPushChannel;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * New homes for a saved search: one home, straight away (instant), or several in a daily or weekly
 * digest, strongest match first. Each home says why it matches.
 */
class NewHomesAlert extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<int>  $deliveryIds  strongest first
     */
    public function __construct(public readonly BuyerSearch $search, public readonly array $deliveryIds, public readonly string $frequency, public readonly int $more = 0) {}

    /**
     * @return list<string|class-string>
     */
    public function via(object $notifiable): array
    {
        $channels = in_array('email', $this->search->channelList(), true) ? ['mail'] : [];
        if ($this->frequency === 'instant' && in_array('push', $this->search->channelList(), true)) {
            $channels[] = WebPushChannel::class;
        }

        return $channels;
    }

    /**
     * @return list<AlertDelivery>
     */
    private function deliveries(): array
    {
        $rows = AlertDelivery::query()->whereIn('id', $this->deliveryIds)->with('listing')->get()->keyBy('id');

        return array_values(array_filter(array_map(fn (int $id) => $rows->get($id), $this->deliveryIds), fn ($d) => $d instanceof AlertDelivery && $d->listing instanceof Listing));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $deliveries = $this->deliveries();
        $listings = app(PublicListings::class);
        $first = $deliveries[0] ?? null;
        $count = count($deliveries) + $this->more;

        $firstListing = $first?->listing;
        $mail = (new MailMessage)->subject(match (true) {
            $firstListing !== null && $count === 1 => 'New home: '.$this->headline($firstListing, $listings),
            default => "{$count} new homes for \"{$this->search->label()}\"",
        });
        $mail->greeting($count === 1 ? 'A new home matches your search' : "{$count} new homes match your search");

        foreach ($deliveries as $delivery) {
            /** @var Listing $listing */
            $listing = $delivery->listing;
            $why = $delivery->reasons !== null && $delivery->reasons !== [] ? ' Why it matches: '.implode(', ', $delivery->reasons).'.' : '';
            $mail->line("**[{$listing->displayAddress()}]({$delivery->url()})**  \n".$listings->price($listing).' · '.$this->rooms($listing).'.'.$why);
        }
        if ($this->more > 0) {
            $mail->line("And {$this->more} more. See them all in your account.");
        }
        if ($first !== null && $count === 1) {
            $mail->action('See the home', $first->url());
        } else {
            $mail->action('See all your matches', AlertMail::base($this->search).'/buyer');
        }

        return AlertMail::footer($mail, $this->search);
    }

    /**
     * @return array{title: string, body: string, url: string, tag: string}
     */
    public function toWebPush(object $notifiable): array
    {
        $first = $this->deliveries()[0] ?? null;
        $listing = $first?->listing;
        $listings = app(PublicListings::class);

        return [
            'title' => $listing !== null ? 'New: '.$this->headline($listing, $listings) : 'New homes for your search',
            'body' => $first !== null && $first->reasons ? implode(' · ', array_slice($first->reasons, 0, 3)) : $this->search->label(),
            'url' => $first?->url() ?? AlertMail::base($this->search).'/buyer',
            'tag' => 'search-'.$this->search->id,
        ];
    }

    /** Records that the alert reached a phone. */
    public function pushed(): void
    {
        AlertDelivery::query()->whereIn('id', $this->deliveryIds)->update(['pushed_at' => now()]);
    }

    private function headline(Listing $listing, PublicListings $listings): string
    {
        return trim(($listing->bedrooms ? $listing->bedrooms.' bed ' : '').mb_strtolower($listings->typeLabel($listing)).' in '.$listing->suburb_name.', '.$listings->price($listing));
    }

    private function rooms(Listing $listing): string
    {
        return implode(' · ', array_filter([
            $listing->bedrooms !== null ? $listing->bedrooms.' bed' : null,
            $listing->bathrooms !== null ? $listing->bathrooms.' bath' : null,
            $listing->car_spaces !== null ? $listing->car_spaces.' car' : null,
        ])) ?: app(PublicListings::class)->typeLabel($listing);
    }
}
