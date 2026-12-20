<?php

namespace App\Domain\Listing\Studio;

use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;

/**
 * The text buyers see for the price, and plain-words warnings about each state's rules on how
 * prices are advertised. Warnings guide; they do not stop the seller saving.
 */
class PriceRules
{
    public static function display(Listing $listing): ?string
    {
        $min = $listing->price_min;
        $max = $listing->price_max;
        $money = fn (int $v): string => '$'.number_format($v);

        return match ($listing->price_mode) {
            'exact' => $min !== null ? $money($min) : null,
            'range' => $min !== null && $max !== null ? $money($min).' – '.$money($max) : null,
            'offers_over' => $min !== null ? 'Offers over '.$money($min) : null,
            'hidden' => $listing->sale_method === SaleMethod::Auction ? 'Auction' : self::contact($listing),
            default => $listing->price_display,
        };
    }

    /** "Contact agent" for an agency's own listing, "Contact seller" for a private seller's (20 Dec 2026). */
    public static function contact(Listing $listing): string
    {
        return $listing->seller_id === null && $listing->agency_id !== null ? 'Contact agent' : 'Contact seller';
    }

    /**
     * @return list<string>
     */
    public static function warnings(Listing $listing): array
    {
        $warnings = [];
        $state = strtoupper($listing->state);

        if ($state === 'VIC' && $listing->price_mode === 'range' && $listing->price_min !== null && $listing->price_max !== null
            && $listing->price_max > $listing->price_min * 1.1) {
            $warnings[] = 'In Victoria an advertised price range can be no more than 10% wide. Narrow the range or show one price.';
        }

        if ($state === 'QLD' && $listing->sale_method === SaleMethod::Auction && $listing->price_mode !== 'hidden') {
            $warnings[] = 'In Queensland, agents cannot publish a price guide for an auction. Choose "Hide the price".';
        }

        if ($listing->price_mode === 'hidden' && $listing->price_min === null) {
            $warnings[] = 'Add a price even when it is hidden, so your listing appears when buyers search by price.';
        }

        return $warnings;
    }
}
