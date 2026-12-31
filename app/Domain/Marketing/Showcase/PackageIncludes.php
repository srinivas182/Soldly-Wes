<?php

namespace App\Domain\Marketing\Showcase;

use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Marketing\PackageServices;
use App\Domain\Seller\SuccessFees\SuccessFees;

/**
 * What a private-seller package includes, written from the package's own settings (Sprint 47.0), so
 * package cards never fall behind what is built. Shown above the lines HQ or the agency typed.
 * Portals and SRE are shown from `channels` and `includes_sre` by the cards themselves.
 */
final class PackageIncludes
{
    /**
     * Every package setting, and how it reaches the cards: 'line' (written here), 'card' (shown by
     * the cards from its own field) or 'not_a_feature'. PackageIncludesTest fails when a new
     * setting is added to SellerPackage without being listed here.
     */
    public const SETTINGS = [
        'photo_enhancements' => 'line',
        'service_level' => 'line', // Sprint 15C.2: who does the work
        'agent_jobs' => 'line',
        'success_fee_kind' => 'line', 'success_fee_cents' => 'line', 'success_fee_percent' => 'line', 'success_fee_cap_cents' => 'line', // Sprint 15C.4
        'includes_phone_line' => 'line',
        'line_minutes_month' => 'line', 'line_texts_month' => 'line', // Sprint 71.5: the private number's monthly limits
        'channels' => 'card',
        'includes_sre' => 'card',
        'storefront_id' => 'not_a_feature', 'slug' => 'not_a_feature', 'name' => 'not_a_feature', 'summary' => 'not_a_feature',
        'price_cents' => 'not_a_feature', 'is_addon' => 'not_a_feature', 'billing_note' => 'not_a_feature', 'features' => 'not_a_feature',
        'highlighted' => 'not_a_feature', 'sort_order' => 'not_a_feature', 'active' => 'not_a_feature', 'audience' => 'not_a_feature',
    ];

    /** @return list<string> */
    public static function lines(SellerPackage $package): array
    {
        // What the agent does for the seller comes first (Sprint 15C.2).
        $lines = PackageServices::sellerLines($package);
        $n = (int) $package->photo_enhancements;
        if ($n > 0) {
            $lines[] = $n === 1 ? '1 AI photo enhancement, honestly labelled' : "{$n} AI photo enhancements, honestly labelled";
        }
        $minutes = (int) $package->line_minutes_month;
        $texts = (int) $package->line_texts_month;
        if (! $package->is_addon && ($minutes > 0 || $texts > 0)) {
            // Sprint 71.5: every private package has a private number for buyers' calls and texts.
            $lines[] = "A private number for buyers' calls and texts ({$minutes} minutes and {$texts} texts a month), so your mobile stays private";
        } elseif ($package->includes_phone_line) {
            $lines[] = 'Your own enquiry phone number, so yours stays private';
        }
        // The fee on sale is always shown, so the seller knows before buying (Sprint 15C.4).
        $fee = SuccessFees::describe($package);
        if ($fee !== null) {
            $lines[] = 'Plus '.$fee; // "Plus $2,000 success fee when your home sells", "Plus 1.5% of the sale price when …"
        }

        return $lines;
    }

    /**
     * The typed lines with anything already generated taken out (same words, any case).
     *
     * @param  list<string>  $typed
     * @param  list<string>  $generated
     * @return list<string>
     */
    public static function withoutRepeats(array $typed, array $generated): array
    {
        $seen = array_map(fn (string $l) => mb_strtolower(trim($l)), $generated);

        return array_values(array_filter($typed, fn (string $l) => ! in_array(mb_strtolower(trim($l)), $seen, true)));
    }
}
