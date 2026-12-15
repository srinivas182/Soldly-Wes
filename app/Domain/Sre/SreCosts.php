<?php

namespace App\Domain\Sre;

use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Shared\Settings\Settings;
use App\Support\Brand;

/**
 * The SRE part of Soldly's packages (Sprint 31.4). A private seller's Soldly package with SRE
 * included shows what Soldly pays socialrealestate.ai as its own invoice line, so the SRE statement
 * (Sprint 32.1) can add it up. The total the seller pays doesn't change.
 */
class SreCosts
{
    public function __construct(private readonly Settings $settings) {}

    public function perPackageCents(): int
    {
        return max(0, (int) $this->settings->get('sre.package_cost_cents', 0));
    }

    /**
     * The invoice lines for a package: the package, and its SRE part where there is one.
     *
     * @return list<array{description: string, cents: int, kind: string|null}>
     */
    public function lines(SellerPackage $package, string $description, int $cents): array
    {
        $sre = $this->perPackageCents();
        if ($package->storefront_id !== null || ! $package->includes_sre || $sre === 0 || $sre > $cents) {
            return [['description' => $description, 'cents' => $cents, 'kind' => null]];
        }

        return [
            ['description' => $description, 'cents' => $cents - $sre, 'kind' => null],
            ['description' => ('Includes publishing to socialrealestate.ai (FlexSale, paid to SRE by '.Brand::name().')'), 'cents' => $sre, 'kind' => 'sre'],
        ];
    }
}
