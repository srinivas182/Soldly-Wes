<?php

declare(strict_types=1);

namespace App\Domain\Seller\Portals;

use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Gst;
use App\Domain\Billing\Invoices\Issuer;
use App\Domain\Billing\Models\Order;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Review\ListingReview;
use App\Domain\Seller\Portals\Notifications\ExtraPortalsToPay;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Jobs\SendToPortal;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Portals for a private seller's listing (Sprint 71.3, Wes's minutes of 31 Dec 2026).
 *
 * socialrealestate.ai and realestate.com.au are in every package. Domain, Homely, Allhomes and view.com.au are off
 * until the seller ticks them; each shows its price first, from HQ's table (postcode, asking price, package). HQ checks
 * the listing and confirms those prices at approval; the listing goes live on the included portals, and the extras wait
 * for the seller to pay. Nothing extra is charged or sent before HQ has confirmed the price.
 */
class PortalExtras
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Only private sellers' listings choose portals this way; agencies keep their own portal settings. */
    public function applies(Listing $listing): bool
    {
        return $listing->seller_id !== null;
    }

    /** @return list<Portal> */
    public function included(Listing $listing): array
    {
        return $this->portals($listing, $this->keys('included'));
    }

    /** @return list<Portal> */
    public function optional(Listing $listing): array
    {
        return $this->portals($listing, $this->keys('optional'));
    }

    /** HQ's price for one extra portal for this listing, before GST, or null when HQ has none and will quote it. */
    public function priceFor(Listing $listing, string $key): ?int
    {
        $postcode = ctype_digit((string) $listing->postcode) ? (int) $listing->postcode : null;
        $price = $listing->price_min ?? $listing->price_max;
        $package = $listing->package?->slug;

        $best = PortalPrice::query()->where('portal_key', $key)->get()
            ->filter(fn (PortalPrice $p) => ($p->postcode_from === null || ($postcode !== null && $postcode >= $p->postcode_from))
                && ($p->postcode_to === null || ($postcode !== null && $postcode <= $p->postcode_to))
                && ($p->price_from === null || ($price !== null && $price >= $p->price_from))
                && ($p->price_to === null || ($price !== null && $price <= $p->price_to))
                && ($p->package_slug === null || $p->package_slug === $package))
            ->sortBy([fn (PortalPrice $a, PortalPrice $b) => $b->specificity() <=> $a->specificity(), fn (PortalPrice $a, PortalPrice $b) => $a->id <=> $b->id])
            ->first();

        return $best?->amount_cents;
    }

    /**
     * What the seller sees in the Studio: every portal, included or with its price, and what they chose.
     *
     * @return array{included: list<array{key: string, name: string}>, optional: list<array{key: string, name: string, cents: int|null, chosen: bool}>, total_cents: int, to_quote: bool, gst_percent: float}
     */
    public function choices(Listing $listing): array
    {
        $chosen = $this->chosen($listing);
        $optional = array_map(fn (Portal $p) => ['key' => $p->key, 'name' => $p->name, 'cents' => $this->priceFor($listing, $p->key), 'chosen' => in_array($p->key, $chosen, true)], $this->optional($listing));
        $picked = array_values(array_filter($optional, fn (array $o) => $o['chosen']));

        return [
            'included' => array_map(fn (Portal $p) => ['key' => $p->key, 'name' => $p->name], $this->included($listing)),
            'optional' => $optional,
            'total_cents' => array_sum(array_map(fn (array $o) => (int) $o['cents'], $picked)),
            'to_quote' => collect($picked)->contains(fn (array $o) => $o['cents'] === null),
            'gst_percent' => Gst::percent(),
        ];
    }

    /** @return list<string> */
    public function chosen(Listing $listing): array
    {
        $allowed = array_map(fn (Portal $p) => $p->key, $this->optional($listing));

        return array_values(array_intersect($allowed, (array) ($listing->extra_portals ?? [])));
    }

    /**
     * The seller's ticks, kept until approval.
     *
     * @param  list<string>  $keys
     */
    public function choose(Listing $listing, array $keys): void
    {
        $allowed = array_map(fn (Portal $p) => $p->key, $this->optional($listing));
        $listing->forceFill(['extra_portals' => array_values(array_intersect($allowed, $keys))])->save();
    }

    /**
     * At "Send for approval": the extras and the prices shown to the seller, for HQ to confirm.
     *
     * @return list<array{key: string, name: string, quoted_cents: int|null}>
     */
    public function snapshot(Listing $listing): array
    {
        return array_values(array_map(fn (array $o) => ['key' => $o['key'], 'name' => $o['name'], 'quoted_cents' => $o['cents']],
            array_filter($this->choices($listing)['optional'], fn (array $o) => $o['chosen'])));
    }

    /**
     * HQ's confirmed price for each extra, checked before the listing is approved: every extra needs a price.
     *
     * @param  array<string, int|string|null>  $prices  cents by portal key, from HQ; empty keeps the quoted price
     * @return list<array{key: string, name: string, quoted_cents: int|null, cents: int}>
     *
     * @throws ValidationException
     */
    public function confirm(ListingReview $review, array $prices): array
    {
        $out = [];
        foreach ($review->extra_portals ?? [] as $extra) {
            $given = $prices[$extra['key']] ?? null;
            $cents = $given !== null && $given !== '' ? (int) $given : ($extra['quoted_cents'] ?? null);
            if ($cents === null || $cents < 0) {
                throw ValidationException::withMessages(['extra_prices.'.$extra['key'] => "Set the price for {$extra['name']}: HQ's table has none for this listing."]);
            }
            $out[] = ['key' => $extra['key'], 'name' => $extra['name'], 'quoted_cents' => $extra['quoted_cents'], 'cents' => $cents];
        }

        return $out;
    }

    /**
     * After approval: extras wait on hold; the seller gets an order to pay. Free extras go straight to the portal.
     *
     * @param  list<array{key: string, name: string, quoted_cents: int|null, cents: int}>  $confirmed
     */
    public function raise(ListingReview $review, array $confirmed, User $by): ?Order
    {
        $listing = $review->listing;
        if ($confirmed === []) {
            return null;
        }
        $paid = array_values(array_filter($confirmed, fn (array $e) => $e['cents'] > 0));
        $free = array_values(array_filter($confirmed, fn (array $e) => $e['cents'] === 0));
        $this->hold($listing, array_column($confirmed, 'key'));
        $this->release($listing, array_column($free, 'key'));
        $review->forceFill(['extra_portals' => $confirmed])->save();
        if ($paid === []) {
            return null;
        }

        $seller = User::query()->find($listing->seller_id);
        $storefront = Storefront::query()->where('is_house', true)->first();
        if ($seller === null) {
            return null;
        }
        $gross = array_sum(array_map(fn (array $e) => Gst::add($e['cents']), $paid)); // prices are before GST; GST goes on top

        $order = DB::transaction(function () use ($listing, $seller, $storefront, $paid, $gross, $review): Order {
            $order = Order::query()->create([
                'kind' => OrderKind::ExtraPortals,
                'status' => OrderStatus::Pending,
                'storefront_id' => $storefront?->id,
                'agency_id' => null,
                'user_id' => $seller->id,
                'listing_id' => $listing->id,
                'buyer_name' => $seller->name,
                'buyer_email' => $seller->email,
                'subtotal_cents' => $gross,
                'discount_cents' => 0,
                'total_cents' => $gross,
                'gst_cents' => Gst::includedIn($gross, Issuer::for(null)->gstRegistered),
            ]);
            foreach ($paid as $extra) {
                $cents = Gst::add($extra['cents']);
                $order->items()->create([
                    'description' => "Listing on {$extra['name']} (".$listing->displayAddress().')',
                    'quantity' => 1,
                    'unit_price_cents' => $cents,
                    'total_cents' => $cents,
                    'is_addon' => true,
                    'kind' => 'portal', // which portal: the review's extra_portals, linked by extra_portals_order_id
                ]);
            }
            $review->forceFill(['extra_portals_order_id' => $order->id])->save();

            return $order;
        });
        $seller->notify(new ExtraPortalsToPay($order, $listing->displayAddress(), array_column($paid, 'name')));
        $this->audit->log('listing.extra_portals_raised', $listing, [], ['order' => $order->public_id, 'portals' => array_column($paid, 'key'), 'total_cents' => $gross], $by);

        return $order;
    }

    /** The seller paid: the extra portals in the order are sent. */
    public function paid(Order $order): void
    {
        if ($order->kind !== OrderKind::ExtraPortals || $order->listing === null) {
            return;
        }
        $keys = array_column($this->paidFor($order), 'key');
        $this->release($order->listing, $keys);
        $this->audit->log('listing.extra_portals_paid', $order->listing, [], ['order' => $order->public_id, 'portals' => $keys]);
    }

    /**
     * Extras paid for, or waiting to be paid, as the seller sees them.
     *
     * @return array{order: string|null, total_cents: int, portals: list<string>, paid: bool}|null
     */
    public function pending(Listing $listing): ?array
    {
        $order = Order::query()->where('kind', OrderKind::ExtraPortals)->where('listing_id', $listing->id)->latest('id')->first();
        if ($order === null) {
            return null;
        }

        return [
            'order' => $order->public_id,
            'total_cents' => (int) $order->total_cents,
            'portals' => array_column($this->paidFor($order), 'name'),
            'paid' => $order->status === OrderStatus::Paid,
        ];
    }

    /** @param list<string> $keys */
    private function hold(Listing $listing, array $keys): void
    {
        foreach (Portal::query()->whereIn('key', $keys)->get() as $portal) {
            ListingPortalState::query()->firstOrCreate(['listing_id' => $listing->id, 'portal_id' => $portal->id], ['status' => PortalListingStatus::OnHold]);
        }
    }

    /**
     * Sends the extras, under the same rule as the included portals: only once HQ's portal account can publish
     * (otherwise they wait on hold with the rest, as PortalSelection does).
     *
     * @param  list<string>  $keys
     */
    private function release(Listing $listing, array $keys): void
    {
        $houseId = config('syndication.house_agency_id');
        $house = $houseId !== null ? Agency::query()->find((int) $houseId) : null;
        if ($house === null || ! $house->canPublishToPortals()) {
            return;
        }
        foreach (Portal::query()->whereIn('key', $keys)->get() as $portal) {
            $state = ListingPortalState::query()->firstOrCreate(['listing_id' => $listing->id, 'portal_id' => $portal->id], ['status' => PortalListingStatus::OnHold]);
            if ($state->status === PortalListingStatus::OnHold) {
                $state->forceFill(['status' => PortalListingStatus::Queued])->save();
                SendToPortal::dispatch($state->id);
            }
        }
    }

    /**
     * @param  list<string>  $keys
     * @return list<Portal>
     */
    /**
     * The extras an order pays for, from the review that raised it.
     *
     * @return list<array{key: string, name: string}>
     */
    private function paidFor(Order $order): array
    {
        $review = ListingReview::query()->where('extra_portals_order_id', $order->id)->first();
        $out = [];
        foreach ($review->extra_portals ?? [] as $extra) {
            if (($extra['cents'] ?? 0) > 0) {
                $out[] = ['key' => $extra['key'], 'name' => $extra['name']];
            }
        }

        return $out;
    }

    /** @return list<string> */
    private function keys(string $group): array
    {
        return array_values(array_map('strval', (array) config("soldly.private_portals.{$group}")));
    }

    /**
     * @param  list<string>  $keys
     * @return list<Portal>
     */
    private function portals(Listing $listing, array $keys): array
    {
        return array_values(Portal::query()->where('is_active', true)->whereIn('key', $keys)->orderBy('sort_order')->get()
            ->filter(fn (Portal $p) => $p->suits($listing))->all());
    }
}
