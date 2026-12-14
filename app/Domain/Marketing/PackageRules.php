<?php

namespace App\Domain\Marketing;

use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Shared\Settings\Settings;
use Illuminate\Validation\ValidationException;

/**
 * Where a seller package is published, and the minimum price for agencies' packages that reach the
 * portals or socialrealestate.ai (Sprint 30.2). Soldly's own packages are priced in admin and have
 * no minimum; add-ons have no channels and no minimum.
 */
class PackageRules
{
    public const CHANNELS = [
        'sre' => 'socialrealestate.ai', // first, and ticked on new packages (Sprint 38.1)
        'rea' => 'realestate.com.au',
        'domain' => 'Domain',
        'website' => 'Our website',
    ];

    /** Channels that make a package subject to the minimum price. */
    public const PAID_CHANNELS = ['rea', 'domain', 'sre'];

    public const DEFAULT_MINIMUM_CENTS = 69500;

    public function __construct(private readonly Settings $settings) {}

    public function minimumCents(): int
    {
        return (int) $this->settings->get('packages.agency_minimum_cents', self::DEFAULT_MINIMUM_CENTS);
    }

    /**
     * @param  list<string>|null  $channels
     */
    public function needsMinimum(?array $channels, bool $isAddon): bool
    {
        return ! $isAddon && array_intersect($channels ?? [], self::PAID_CHANNELS) !== [];
    }

    /** An agency package priced below today's minimum (after HQ raised it). */
    public function belowMinimum(SellerPackage $package): bool
    {
        return $package->storefront_id !== null
            && $this->needsMinimum($package->channels, $package->is_addon)
            && $package->price_cents < $this->minimumCents();
    }

    /**
     * @param  list<string>  $channels
     *
     * @throws ValidationException
     */
    public function assertPrice(array $channels, int $priceCents, bool $isAddon): void
    {
        if ($this->needsMinimum($channels, $isAddon) && $priceCents < $this->minimumCents()) {
            $min = '$'.number_format($this->minimumCents() / 100, $this->minimumCents() % 100 === 0 ? 0 : 2);
            throw ValidationException::withMessages([
                'price' => "Packages that publish to socialrealestate.ai, realestate.com.au or Domain start at {$min}. Lower the price only for a website-only package.",
            ]);
        }
    }

    /**
     * Keep known channels in a fixed order.
     *
     * @param  array<mixed>  $channels
     * @return list<string>
     */
    public function clean(array $channels): array
    {
        return array_values(array_filter(array_keys(self::CHANNELS), fn (string $c) => in_array($c, $channels, true)));
    }
}
