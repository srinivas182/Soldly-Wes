<?php

namespace App\Domain\Seller\Checkout;

use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Marketing\Showcase\PackageIncludes;
use Illuminate\Validation\ValidationException;

/**
 * "Your package" on My sale (Sprint 75.2, minutes of 2 Jan 2027): the package a listing is on, what it includes, and the
 * bigger packages the seller can move to, each priced at the difference only (as the checkout charges it). A listing
 * without a package gets the packages to choose from. Nothing is bought here: each choice opens the checkout with it
 * picked, so the seller sees the total and pays there.
 */
class PackageChoices
{
    public function __construct(private readonly SellerCheckout $checkout) {}

    /**
     * @return array{current: array{name: string, included: list<string>}|null, options: list<array{slug: string, name: string, summary: string|null, adds: list<string>, pay_cents: int, pay: string, upgrade: bool, highlighted: bool}>}|null
     */
    public function forListing(Listing $listing): ?array
    {
        try {
            $storefront = $this->checkout->storefrontFor($listing);
        } catch (ValidationException) {
            return null;
        }
        if (! $storefront->offersPrivateSelling()) {
            return null;
        }

        $packages = $storefront->sellerPackages()->active()->ordered()->get()
            ->filter(fn (SellerPackage $p) => ! $p->is_addon && $p->audience === $this->checkout->audienceFor($listing))
            ->values();
        $current = $listing->seller_package_id !== null ? $packages->firstWhere('id', $listing->seller_package_id) ?? SellerPackage::query()->find($listing->seller_package_id) : null;
        $have = $current !== null ? $this->lines($current) : [];

        $options = [];
        foreach ($packages as $package) {
            if ($current !== null && $package->price_cents <= $current->price_cents) {
                continue;
            }
            $pay = $current !== null ? $package->chargeCents() - $current->chargeCents() : $package->chargeCents();
            $options[] = [
                'slug' => $package->slug,
                'name' => $package->name,
                'summary' => $package->summary,
                // What it adds to the current package (or, with none yet, its first few inclusions).
                'adds' => array_slice(array_diff($this->lines($package), $have), 0, 4),
                'pay_cents' => $pay,
                'pay' => self::dollars($pay),
                'upgrade' => $current !== null,
                'highlighted' => (bool) $package->highlighted,
            ];
        }

        return [
            'current' => $current === null ? null : ['name' => $current->name, 'included' => array_slice($have, 0, 6)],
            'options' => array_slice($options, 0, 3),
        ];
    }

    /** "$300" for whole dollars, "$329.50" otherwise: the amount charged, GST included where it applies. */
    private static function dollars(int $cents): string
    {
        return '$'.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2);
    }

    /**
     * Everything a package includes, in the words buyers and sellers see on the packages page.
     *
     * @return list<string>
     */
    private function lines(SellerPackage $package): array
    {
        return array_values(array_unique(array_filter([...PackageIncludes::lines($package), ...($package->features ?? [])], 'is_string')));
    }
}
