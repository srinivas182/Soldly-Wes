<?php

namespace App\Domain\Billing\PayLater;

use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Payments;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Pay at settlement (Sprint 48.3). HQ connects Property.Credit and CampaignAgent for Soldly's own
 * packages; each agency connects its own account for its storefront. The vendor chooses; the
 * application happens on the partner's own form. Until a partner gives us an API, the approval is
 * confirmed by hand with the partner's reference, and the partner is told by email when the home
 * sells or is withdrawn, so repayment happens at settlement. We don't recommend a lender.
 */
class PayLater
{
    public const PARTNERS = [
        'property_credit' => ['name' => 'Property.Credit', 'website' => 'https://property.credit'],
        'campaignagent' => ['name' => 'CampaignAgent', 'website' => 'https://campaignagent.com.au'],
    ];

    public function __construct(private readonly Payments $payments, private readonly AuditLogger $audit) {}

    /**
     * The partners a vendor can choose for this storefront.
     *
     * @return Collection<int, PayLaterPartner>
     */
    public function available(Storefront $storefront): Collection
    {
        return PayLaterPartner::query()->where('enabled', true)
            ->when($storefront->is_house, fn ($q) => $q->whereNull('agency_id'), fn ($q) => $q->where('agency_id', $storefront->agency_id))
            ->orderBy('partner')->get();
    }

    /** The vendor chose a partner: the order waits for approval and they go to the partner's form. */
    public function start(Order $order, Storefront $storefront, string $partner): string
    {
        $order->refresh(); // a new order's status comes from the database default
        $chosen = $this->available($storefront)->firstWhere('partner', $partner);
        if ($chosen === null || $order->status !== OrderStatus::Pending || $order->total_cents <= 0) {
            throw ValidationException::withMessages(['pay_with' => 'That payment option is not available.']);
        }
        $order->forceFill(['pay_later_partner' => $partner, 'pay_later_status' => 'awaiting', 'payment_method' => $partner])->save();
        $listing = $order->listing;
        $amount = number_format($order->total_cents / 100, 2, '.', '');
        Notification::route('mail', $chosen->notify_email)->notify(new PayLaterNotice('New pay-at-settlement application from '.Brand::name().": {$order->public_id}", [
            "{$order->buyer_name} ({$order->buyer_email}) chose {$chosen->name()} to pay {$amount} AUD at settlement for {$listing?->displayAddress()}.",
            "Our reference: {$order->public_id}. Please quote it when you approve or decline, so the listing can go live.",
        ]));
        $this->audit->log('order.pay_later_chosen', $order, [], ['partner' => $partner]);
        $sep = str_contains($chosen->application_url, '?') ? '&' : '?';

        return $chosen->application_url.$sep.http_build_query(['reference' => $order->public_id, 'amount' => $amount, 'address' => (string) $listing?->displayAddress(),
            'name' => $order->buyer_name, 'email' => $order->buyer_email]);
    }

    /** The partner approved: the order is paid by the partner and the listing carries on. */
    public function approve(Order $order, string $reference, User $by): void
    {
        $this->owned($order);
        $order->forceFill(['pay_later_status' => 'approved', 'pay_later_reference' => mb_substr($reference, 0, 80)])->save();
        $this->payments->markPaid($order, null, (string) $order->pay_later_partner);
        $this->audit->log('order.pay_later_approved', $order, [], ['partner' => $order->pay_later_partner, 'reference' => $reference], $by);
    }

    /** The partner declined: the vendor can still pay by card. */
    public function decline(Order $order, User $by): void
    {
        $this->owned($order);
        $order->forceFill(['pay_later_status' => 'declined', 'payment_method' => null])->save();
        $this->audit->log('order.pay_later_declined', $order, [], ['partner' => $order->pay_later_partner], $by);
    }

    /** The home sold or was withdrawn: the partner is told, once, so repayment happens. */
    public function listingClosed(Listing $listing): int
    {
        if (! in_array($listing->status, [ListingStatus::Sold, ListingStatus::Withdrawn], true)) {
            return 0;
        }
        $n = 0;
        foreach (Order::query()->where('listing_id', $listing->id)->where('pay_later_status', 'approved')->whereNull('pay_later_notified_at')->get() as $order) {
            $partner = PayLaterPartner::query()->where('partner', $order->pay_later_partner)
                ->where(fn ($q) => $order->agency_id === null ? $q->whereNull('agency_id') : $q->where('agency_id', $order->agency_id))->first();
            if ($partner === null) {
                continue;
            }
            $what = $listing->status === ListingStatus::Sold ? 'has sold' : 'has been withdrawn from sale';
            Notification::route('mail', $partner->notify_email)->notify(new PayLaterNotice("{$listing->displayAddress()} {$what} ({$order->pay_later_reference})", [
                "{$listing->displayAddress()} {$what}. Your reference {$order->pay_later_reference}, our reference {$order->public_id}, ".number_format($order->total_cents / 100, 2).' AUD.',
                'Repayment is due under your terms with the vendor.',
            ]));
            $order->forceFill(['pay_later_notified_at' => now()])->save();
            $this->audit->log('order.pay_later_notified', $order, [], ['status' => $listing->status->value]);
            $n++;
        }

        return $n;
    }

    private function owned(Order $order): void
    {
        if ($order->pay_later_status !== 'awaiting' || $order->status !== OrderStatus::Pending) {
            throw ValidationException::withMessages(['order' => 'This order is not waiting for finance approval.']);
        }
    }
}
