<?php

namespace App\Domain\Agency\Subscriptions;

use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Billing\Gst;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Support\Brand;

/**
 * Keeps a Stripe product and a monthly and yearly price for each agency plan. Stripe prices
 * cannot be edited, so when the admin changes a plan's price a new Stripe price is made and
 * the old one archived. Existing subscribers stay on their price until they change plan, or HQ
 * moves them to the current prices (Sprint 38.4). Prices sent to Stripe include GST at HQ's rate.
 */
class StripePlanSync
{
    public function __construct(private readonly StripeClient $stripe) {}

    public function sync(AgencyPlan $plan): void
    {
        if ($plan->stripe_product_id === null) {
            $product = $this->stripe->post('/v1/products', [
                'name' => Brand::name().' '.$plan->name,
                'metadata' => ['plan' => $plan->slug],
            ], idempotencyKey: 'soldly-plan-product-'.$plan->id);
            $plan->forceFill(['stripe_product_id' => (string) $product['id']])->save();
        }

        foreach (BillingInterval::cases() as $interval) {
            $this->price($plan, $interval);
        }
    }

    /**
     * The Stripe price for the extra-agent or SRE-feed part of a plan (Sprint 30.1), made if needed.
     * Like plan prices, a changed amount gets a new Stripe price and the old one is archived.
     */
    public function componentPrice(AgencyPlan $plan, string $component, BillingInterval $interval): string
    {
        $cents = match ($component) {
            PlanPricing::EXTRA_AGENT => $interval === BillingInterval::Year ? $plan->extra_agent_yearly_cents : $plan->extra_agent_monthly_cents,
            PlanPricing::SRE_FEED => $interval === BillingInterval::Year ? $plan->sre_feed_yearly_cents : $plan->sre_feed_monthly_cents,
            default => throw new \InvalidArgumentException("Unknown plan component {$component}."),
        };
        $cents = Gst::add($cents); // Stripe charges the price plus GST (Sprint 38.4)
        $key = $component.'_'.$interval->value;
        $prices = $plan->stripe_component_prices ?? [];
        $current = $prices[$key] ?? null;

        if ($current !== null && $current['cents'] === $cents) {
            return $current['id'];
        }

        if ($plan->stripe_product_id === null) {
            $this->sync($plan);
        }

        $price = $this->stripe->post('/v1/prices', [
            'product' => $plan->stripe_product_id,
            'currency' => 'aud',
            'unit_amount' => $cents,
            'tax_behavior' => 'inclusive',
            'recurring' => ['interval' => $interval->value],
            'nickname' => $component === PlanPricing::EXTRA_AGENT ? 'Extra agent' : 'socialrealestate.ai feed',
            'metadata' => ['plan' => $plan->slug, 'component' => $component, 'gst_percent' => (string) Gst::percent()],
        ], idempotencyKey: "soldly-plan-component-{$plan->id}-{$key}-{$cents}");

        if ($current !== null) {
            $this->stripe->post('/v1/prices/'.$current['id'], ['active' => 'false']);
        }

        $prices[$key] = ['id' => (string) $price['id'], 'cents' => $cents];
        $plan->forceFill(['stripe_component_prices' => $prices])->save();

        return (string) $price['id'];
    }

    /**
     * Which extra part of a plan a Stripe price is for, by id or, for an archived price, by the
     * metadata we gave it (Sprint 38.4: subscribers not yet moved are still on old prices).
     *
     * @param  array<string, mixed>|null  $price  the price object from Stripe, when there is one
     */
    public function componentFromPrice(string $priceId, ?array $price = null): ?string
    {
        $component = $price['metadata']['component'] ?? null;
        if (in_array($component, [PlanPricing::EXTRA_AGENT, PlanPricing::SRE_FEED], true)) {
            return $component;
        }
        foreach (AgencyPlan::query()->whereNotNull('stripe_component_prices')->get() as $plan) {
            foreach ($plan->stripe_component_prices ?? [] as $key => $price) {
                if ($price['id'] === $priceId) {
                    return str_starts_with($key, PlanPricing::EXTRA_AGENT) ? PlanPricing::EXTRA_AGENT : PlanPricing::SRE_FEED;
                }
            }
        }

        return null;
    }

    /** The Stripe price id for a plan and interval, making one if needed. */
    public function price(AgencyPlan $plan, BillingInterval $interval): string
    {
        $prefix = $interval === BillingInterval::Year ? 'stripe_yearly_price' : 'stripe_monthly_price';
        $cents = Gst::add($interval === BillingInterval::Year ? $plan->yearly_price_cents : $plan->monthly_price_cents); // plus GST (Sprint 38.4)
        $current = $plan->getAttribute($prefix.'_id');

        if (is_string($current) && (int) $plan->getAttribute($prefix.'_cents') === $cents) {
            return $current;
        }

        if ($plan->stripe_product_id === null) {
            $this->sync($plan);

            return (string) $plan->getAttribute($prefix.'_id');
        }

        $price = $this->stripe->post('/v1/prices', [
            'product' => $plan->stripe_product_id,
            'currency' => 'aud',
            'unit_amount' => $cents,
            'tax_behavior' => 'inclusive',
            'recurring' => ['interval' => $interval->value],
            'metadata' => ['plan' => $plan->slug, 'gst_percent' => (string) Gst::percent()],
        ], idempotencyKey: "soldly-plan-price-{$plan->id}-{$interval->value}-{$cents}");

        if (is_string($current)) {
            $this->stripe->post('/v1/prices/'.$current, ['active' => 'false']);
        }

        $plan->forceFill([$prefix.'_id' => (string) $price['id'], $prefix.'_cents' => $cents])->save();

        return (string) $price['id'];
    }

    /**
     * Find a plan and interval from a Stripe price id.
     *
     * @param  array<string, mixed>|null  $price  the price object from Stripe, when there is one
     * @return array{0: AgencyPlan, 1: BillingInterval}|null
     */
    public function fromPrice(string $priceId, ?array $price = null): ?array
    {
        $plan = AgencyPlan::query()->where('stripe_monthly_price_id', $priceId)->first();
        if ($plan !== null) {
            return [$plan, BillingInterval::Month];
        }
        $plan = AgencyPlan::query()->where('stripe_yearly_price_id', $priceId)->first();
        if ($plan !== null) {
            return [$plan, BillingInterval::Year];
        }

        // An archived plan price, known by its metadata (Sprint 38.4).
        $slug = $price['metadata']['plan'] ?? null;
        $interval = BillingInterval::tryFrom((string) ($price['recurring']['interval'] ?? ''));
        if (! is_string($slug) || isset($price['metadata']['component']) || $interval === null) {
            return null;
        }
        $plan = AgencyPlan::query()->where('slug', $slug)->first();

        return $plan !== null ? [$plan, $interval] : null;
    }
}
