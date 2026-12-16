<?php

namespace App\Domain\Seller\SuccessFees;

use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Gst;
use App\Domain\Billing\Invoices\Issuer;
use App\Domain\Billing\Models\Order;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Seller\SuccessFees\Notifications\SuccessFeeDue;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 15C.4: a fee on sale from an agency package. The seller accepted it at checkout; when the
 * listing is marked sold, the seller is sent the fee to pay to the agency's own Stripe account (or at
 * settlement, where the agency offers it). The agency can waive it.
 */
class SuccessFees
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** "1.5% of the sale price (up to $15,000)" or "$2,000 when it sells"; null when there's no fee. */
    public static function describe(SellerPackage $package): ?string
    {
        return match ($package->success_fee_kind) {
            'fixed' => (int) $package->success_fee_cents > 0 ? self::money((int) $package->success_fee_cents).' success fee when your home sells' : null,
            'percent' => (float) $package->success_fee_percent > 0
                ? rtrim(rtrim(number_format((float) $package->success_fee_percent, 2), '0'), '.').'% of the sale price when your home sells'
                    .((int) $package->success_fee_cap_cents > 0 ? ' (up to '.self::money((int) $package->success_fee_cap_cents).')' : '')
                : null,
            default => null,
        };
    }

    /** The fee in cents, GST included; null when it can't be worked out (a percentage with no sale price). */
    public static function amountCents(SellerPackage $package, ?int $soldPriceDollars): ?int
    {
        return match ($package->success_fee_kind) {
            'fixed' => (int) $package->success_fee_cents > 0 ? (int) $package->success_fee_cents : null,
            'percent' => $soldPriceDollars === null || $soldPriceDollars <= 0 || (float) $package->success_fee_percent <= 0 ? null : (function () use ($package, $soldPriceDollars): int {
                $fee = (int) round($soldPriceDollars * 100 * (float) $package->success_fee_percent / 100);
                $cap = (int) $package->success_fee_cap_cents;

                return $cap > 0 ? min($fee, $cap) : $fee;
            })(),
            default => null,
        };
    }

    /**
     * The listing sold: raise the fee once, payable to the agency, and tell the seller. Returns the
     * order, or null when there is nothing to charge (no fee, no seller, no payments account, or a
     * percentage fee before the sale price is entered: it is raised when the price is saved).
     */
    public function onSold(Listing $listing): ?Order
    {
        if ($listing->status !== ListingStatus::Sold || $listing->seller_id === null || $listing->seller_package_id === null) {
            return null;
        }
        $package = SellerPackage::query()->find($listing->seller_package_id);
        $storefront = $package?->storefront_id !== null ? Storefront::query()->with(['agency', 'paymentAccount'])->find($package->storefront_id) : null;
        $amount = $package !== null ? self::amountCents($package, $listing->sold_price !== null ? (int) $listing->sold_price : null) : null;
        $seller = User::query()->find($listing->seller_id);
        $account = $storefront?->paymentAccount;
        if ($package === null || $storefront === null || $storefront->is_house || $amount === null || $seller === null || $account?->canTakePayments() !== true) {
            return null;
        }

        $order = DB::transaction(function () use ($listing, $package, $storefront, $amount, $seller, $account): ?Order {
            if (Order::query()->where('kind', OrderKind::SuccessFee)->where('listing_id', $listing->id)->lockForUpdate()->exists()) {
                return null;
            }
            $order = Order::query()->create([
                'kind' => OrderKind::SuccessFee,
                'status' => OrderStatus::Pending,
                'storefront_id' => $storefront->id,
                'agency_id' => $storefront->agency_id,
                'user_id' => $seller->id,
                'listing_id' => $listing->id,
                'buyer_name' => $seller->name,
                'buyer_email' => $seller->email,
                'subtotal_cents' => $amount,
                'discount_cents' => 0,
                'total_cents' => $amount,
                'gst_cents' => Gst::includedIn($amount, Issuer::for($storefront->agency)->gstRegistered),
                'stripe_account' => $account->stripe_account_id,
            ]);
            $order->items()->create([
                'seller_package_id' => $package->id,
                'description' => "Success fee: {$package->name} (".$listing->displayAddress().')',
                'quantity' => 1,
                'unit_price_cents' => $amount,
                'total_cents' => $amount,
                'is_addon' => false,
            ]);

            return $order;
        });
        if ($order !== null) {
            $seller->notify(new SuccessFeeDue($order, $listing->displayAddress(), $storefront->name));
            $this->audit->log('success_fee.raised', $order, [], ['amount_cents' => $amount, 'listing' => $listing->public_id]);
        }

        return $order;
    }

    /** The agency waives a fee that hasn't been paid. */
    public function waive(Order $order, User $by): void
    {
        abort_unless($order->kind === OrderKind::SuccessFee && $order->status === OrderStatus::Pending, 422, 'Only an unpaid success fee can be waived.');
        $order->forceFill(['status' => OrderStatus::Cancelled])->save();
        $this->audit->log('success_fee.waived', $order, [], ['amount_cents' => $order->total_cents], $by);
    }

    private static function money(int $cents): string
    {
        return '$'.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2);
    }
}
