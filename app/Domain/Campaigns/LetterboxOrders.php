<?php

namespace App\Domain\Campaigns;

use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Campaigns\Models\LetterboxOrder;
use App\Domain\Campaigns\Models\LetterboxPartner;
use App\Domain\Campaigns\Notifications\LetterboxNotice;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Letterbox drops through Get Help partners (Sprint 12.5): the agency picks the piece, the area
 * and how many; the partner for the listing's state prints and delivers them, respecting "No
 * junk mail" signs, and uploads proof of delivery from a private link.
 */
class LetterboxOrders
{
    public function __construct(private readonly StripeClient $stripe, private readonly AuditLogger $audit, private readonly MediaStore $store) {}

    public function partnerFor(Listing $listing): ?LetterboxPartner
    {
        $state = strtoupper((string) $listing->state);

        return LetterboxPartner::query()->where('active', true)->get()->first(fn (LetterboxPartner $p) => in_array($state, array_map('strtoupper', $p->states), true));
    }

    /**
     * The price for a drop, GST included, with SoldSolo's fee inside it.
     *
     * @return array{price_cents: int, fee_cents: int, partner: LetterboxPartner}
     *
     * @throws ValidationException
     */
    public function quote(Listing $listing, string $piece, int $quantity): array
    {
        $partner = $this->partnerFor($listing);
        if ($partner === null) {
            throw ValidationException::withMessages(['quantity' => 'There isn\'t a letterbox partner in '.strtoupper((string) $listing->state).' yet. Download the PDF to print it yourself.']);
        }
        if ($quantity < $partner->minimum || $quantity > 20000) {
            throw ValidationException::withMessages(['quantity' => "Order between {$partner->minimum} and 20,000."]);
        }
        $rate = $piece === 'postcard' ? $partner->postcard_cents_per_100 : $partner->dl_cents_per_100;
        $base = (int) ceil($quantity * $rate / 100);
        $fee = (int) round($base * (int) config('campaigns.letterbox_fee_percent', 10) / 100);

        return ['price_cents' => $base + $fee, 'fee_cents' => $fee, 'partner' => $partner];
    }

    /** Stripe Checkout for the drop; the order is placed with the partner once it's paid. */
    public function checkoutUrl(Agency $agency, Listing $listing, ?int $campaignId, string $piece, string $moment, int $quantity, string $area, User $by, string $successUrl, string $cancelUrl): string
    {
        if (! in_array($piece, ['postcard', 'dl_flyer'], true) || ! in_array($moment, ['just_listed', 'sold'], true)) {
            throw ValidationException::withMessages(['piece' => 'Choose a postcard or a DL flyer.']);
        }
        if (! DB::table('listing_marketing_assets')->where('listing_id', $listing->id)->where('kind', $piece)->where('variant', $moment)->exists()) {
            throw ValidationException::withMessages(['piece' => 'Make the marketing pieces first, so there is something to print.']);
        }
        $quote = $this->quote($listing, $piece, $quantity);
        $order = LetterboxOrder::query()->create([
            'agency_id' => $agency->id, 'campaign_id' => $campaignId, 'listing_id' => $listing->id, 'letterbox_partner_id' => $quote['partner']->id, 'user_id' => $by->id,
            'piece' => $piece, 'moment' => $moment, 'quantity' => $quantity, 'area' => mb_substr(trim($area), 0, 500), 'price_cents' => $quote['price_cents'],
            'fee_cents' => $quote['fee_cents'], 'partner_token' => Str::lower(Str::random(32)),
        ]);
        $session = $this->stripe->post('/v1/checkout/sessions', [
            'mode' => 'payment', 'currency' => 'aud', 'customer_email' => $by->email, 'client_reference_id' => 'letterbox-'.$order->id,
            'line_items' => [['quantity' => 1, 'price_data' => ['currency' => 'aud', 'unit_amount' => $quote['price_cents'],
                'product_data' => ['name' => 'Letterbox drop: '.number_format($quantity).' '.($piece === 'postcard' ? 'postcards' : 'DL flyers'), 'description' => $listing->displayAddress()]]]],
            'metadata' => ['letterbox_order_id' => (string) $order->id],
            'success_url' => $successUrl.(str_contains($successUrl, '?') ? '&' : '?').'session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $cancelUrl,
        ], null, 'letterbox-'.$order->id);
        $order->forceFill(['stripe_session_id' => (string) $session['id']])->save();
        $this->audit->log('letterbox.checkout', $order, [], ['quantity' => $quantity], $by);

        return (string) $session['url'];
    }

    public function completeCheckout(string $sessionId): ?LetterboxOrder
    {
        $session = $this->stripe->get('/v1/checkout/sessions/'.rawurlencode($sessionId));
        $order = LetterboxOrder::query()->where('stripe_session_id', (string) ($session['id'] ?? ''))->first();
        if ($order === null || ($session['payment_status'] ?? null) !== 'paid') {
            return null;
        }

        return $this->paid($order);
    }

    /** Paid (from the return or the webhook, safe twice): the partner gets the job with the print file. */
    public function paid(LetterboxOrder $order): LetterboxOrder
    {
        $updated = LetterboxOrder::query()->whereKey($order->id)->where('status', 'pending')->update(['status' => 'paid', 'paid_at' => now(), 'updated_at' => now()]);
        $order->refresh();
        if ($updated === 1) {
            $partner = $order->partner;
            if ($partner !== null) {
                Notification::route('mail', $partner->email)->notify(new LetterboxNotice($order, url('/letterbox/'.$order->partner_token)));
            }
            $this->audit->log('letterbox.paid', $order, [], ['price' => $order->price_cents]);
        }

        return $order;
    }

    /** The partner's private page: the print file's address, and progress with proof. */
    public function printFile(LetterboxOrder $order): ?string
    {
        $path = DB::table('listing_marketing_assets')->where('listing_id', $order->listing_id)->where('kind', $order->piece)->where('variant', $order->moment)->value('path');

        return is_string($path) ? $this->store->url($path, 60 * 24) : null;
    }

    /**
     * @param  list<UploadedFile>  $photos
     *
     * @throws ValidationException
     */
    public function progress(LetterboxOrder $order, string $status, array $photos): void
    {
        if (! in_array($order->status, ['paid', 'printing'], true) || ! in_array($status, ['printing', 'delivered'], true)) {
            throw ValidationException::withMessages(['status' => 'This order can\'t be changed now.']);
        }
        if ($status === 'delivered' && $photos === []) {
            throw ValidationException::withMessages(['photos' => 'Add at least one photo as proof of delivery.']);
        }
        $proof = $order->proof ?? [];
        foreach ($photos as $photo) {
            $path = "letterbox/{$order->id}/".Str::lower(Str::random(12)).'.jpg';
            $this->store->put($path, (string) file_get_contents((string) $photo->getRealPath()), 'image/jpeg');
            $proof[] = $path;
        }
        $order->forceFill(['status' => $status, 'proof' => $proof, 'delivered_at' => $status === 'delivered' ? now() : null])->save();
        $this->audit->log('letterbox.'.$status, $order);
    }
}
