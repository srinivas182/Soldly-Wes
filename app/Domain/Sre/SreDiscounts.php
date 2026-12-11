<?php

namespace App\Domain\Sre;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Billing\Stripe\StripeException;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Storefront\Models\Storefront;

/**
 * The socialrealestate.ai member price: a percentage off the agency subscription (a Stripe
 * coupon on the subscription, so it ends at the next renewal once membership ends) and off seller
 * packages on SoldSolo's own storefront. Percentages are set by the SoldSolo team in the admin area.
 */
class SreDiscounts
{
    public function __construct(
        private readonly Settings $settings,
        private readonly StripeClient $stripe,
        private readonly AuditLogger $audit,
    ) {}

    public function agencyPercent(): int
    {
        return max(0, min(100, (int) $this->settings->get('sre.agency_discount_percent', 20)));
    }

    public function sellerPercent(): int
    {
        return max(0, min(100, (int) $this->settings->get('sre.seller_discount_percent', 15)));
    }

    /** Member discount on a seller package total, in cents (SoldSolo's own storefront only). */
    public function sellerDiscount(Storefront $storefront, ?int $userId, int $subtotal): int
    {
        if (! $storefront->is_house || $userId === null || $subtotal <= 0) {
            return 0;
        }
        $membership = SreMembership::query()->where('user_id', $userId)->first();

        return $membership !== null && $membership->isMember() ? (int) round($subtotal * $this->sellerPercent() / 100) : 0;
    }

    /**
     * Stripe Checkout discounts for an agency subscribing while a member.
     *
     * @return list<array{coupon: string}>
     */
    public function checkoutDiscounts(Agency $agency): array
    {
        $membership = SreMembership::query()->where('agency_id', $agency->id)->first();
        if ($membership === null || ! $membership->isMember() || $this->agencyPercent() === 0 || ! $this->stripe->configured()) {
            return [];
        }
        $coupon = $this->coupon($this->agencyPercent());
        $membership->forceFill(['discount_coupon' => $coupon])->save();

        return [['coupon' => $coupon]];
    }

    /** Puts the member price on (or takes it off) the agency's live Stripe subscription. */
    public function syncAgency(SreMembership $membership): void
    {
        if ($membership->agency_id === null || ! $this->stripe->configured()) {
            return;
        }
        $subscription = AgencySubscription::query()->where('agency_id', $membership->agency_id)->first();
        $stripeId = $subscription?->stripe_subscription_id;
        $wanted = $membership->isMember() && $this->agencyPercent() > 0 ? $this->coupon($this->agencyPercent()) : null;
        if ($wanted === $membership->discount_coupon) {
            return;
        }

        if ($stripeId !== null) {
            if ($wanted !== null) {
                $this->stripe->post('/v1/subscriptions/'.$stripeId, ['discounts' => [['coupon' => $wanted]]]);
            } else {
                try {
                    $this->stripe->delete('/v1/subscriptions/'.$stripeId.'/discount');
                } catch (StripeException $e) {
                    if ($e->getCode() !== 404) {
                        throw $e;
                    }
                }
            }
        }
        $old = $membership->discount_coupon;
        $membership->forceFill(['discount_coupon' => $stripeId !== null ? $wanted : ($wanted === null ? null : $old)])->save();
        $this->audit->log($wanted !== null ? 'sre.discount_applied' : 'sre.discount_removed', $membership, ['coupon' => $old], ['coupon' => $wanted]);
    }

    /** The Stripe coupon for a percentage, created the first time it is needed. */
    private function coupon(int $percent): string
    {
        $id = 'sre-member-'.$percent;
        try {
            $this->stripe->get('/v1/coupons/'.$id);
        } catch (StripeException $e) {
            if ($e->getCode() !== 404) {
                throw $e;
            }
            $this->stripe->post('/v1/coupons', ['id' => $id, 'percent_off' => $percent, 'duration' => 'forever', 'name' => "socialrealestate.ai member ({$percent}% off)"], idempotencyKey: 'soldly-coupon-'.$id);
        }

        return $id;
    }
}
