<?php

namespace App\Domain\Billing\Promo;

use App\Domain\Storefront\Models\Storefront;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Looking up, pricing and redeeming promo codes. A code only ever applies on the storefront
 * that created it, never takes a price below zero, and is counted as used once paid.
 */
class PromoCodes
{
    public static function normalise(string $code): string
    {
        return Str::upper(preg_replace('/[^A-Za-z0-9\-]/', '', $code) ?? '');
    }

    /**
     * A usable code on this storefront, or a validation error for the "promo_code" field.
     *
     * @param  list<string>  $packageSlugs  what is being bought
     *
     * @throws ValidationException
     */
    public function find(?Storefront $storefront, string $code, array $packageSlugs): PromoCode
    {
        $promo = PromoCode::query()
            ->where('storefront_id', $storefront === null || $storefront->is_house ? null : $storefront->id)
            ->where('code', self::normalise($code))
            ->first();

        if ($promo === null || ! $promo->active) {
            throw ValidationException::withMessages(['promo_code' => 'That promo code is not valid.']);
        }
        if ($promo->starts_at !== null && $promo->starts_at->isFuture()) {
            throw ValidationException::withMessages(['promo_code' => 'That promo code is not active yet.']);
        }
        if ($promo->expires_at !== null && $promo->expires_at->isPast()) {
            throw ValidationException::withMessages(['promo_code' => 'That promo code has expired.']);
        }
        if ($promo->max_uses !== null && $promo->uses >= $promo->max_uses) {
            throw ValidationException::withMessages(['promo_code' => 'That promo code has been used up.']);
        }
        $only = $promo->package_slugs ?? [];
        if ($only !== [] && array_intersect($only, $packageSlugs) === []) {
            throw ValidationException::withMessages(['promo_code' => 'That promo code does not apply to this package.']);
        }

        return $promo;
    }

    /**
     * Discount in cents on the eligible part of the order.
     *
     * @param  array<string, int>  $linesBySlug  package slug => price in cents
     */
    public function discount(PromoCode $promo, array $linesBySlug): int
    {
        $only = $promo->package_slugs ?? [];
        $eligible = array_sum($only === [] ? $linesBySlug : array_intersect_key($linesBySlug, array_flip($only)));

        $discount = $promo->kind === 'percent'
            ? (int) round($eligible * $promo->amount / 10000)
            : $promo->amount;

        return max(0, min($discount, $eligible));
    }

    /** Count a paid use. Returns false if the code ran out in the meantime (the sale still stands). */
    public function redeem(PromoCode $promo): bool
    {
        return DB::table('promo_codes')
            ->where('id', $promo->id)
            ->where(fn ($q) => $q->whereNull('max_uses')->orWhereColumn('uses', '<', 'max_uses'))
            ->increment('uses') === 1;
    }
}
