<?php

namespace App\Domain\Billing;

use App\Domain\Shared\Settings\Settings;

/**
 * GST maths in cents. HQ sets the rate in Admin → Pricing (Sprint 38.4; 10% unless changed).
 * Soldly's own prices are shown without GST, and GST is added on top when it charges
 * (Gst::add). Amounts already paid include GST, so the GST in them is worked back out
 * (Gst::includedIn).
 */
final class Gst
{
    public const SETTING = 'billing.gst_percent';

    public const DEFAULT_PERCENT = 10.0;

    /** The GST rate HQ set, as a percentage. */
    public static function percent(): float
    {
        $value = app(Settings::class)->get(self::SETTING);

        return is_numeric($value) ? max(0.0, min(50.0, (float) $value)) : self::DEFAULT_PERCENT;
    }

    /** Whether Soldly charges GST: it is registered and the rate is above zero. */
    public static function charged(): bool
    {
        return (bool) config('soldly.legal.gst_registered', true) && self::percent() > 0;
    }

    /** The GST Soldly adds to one of its own prices (none when it doesn't charge GST). */
    public static function on(int $exCents): int
    {
        return self::charged() ? (int) round($exCents * self::percent() / 100) : 0;
    }

    /** One of Soldly's own prices with GST added: what the customer pays. */
    public static function add(int $exCents): int
    {
        return $exCents + self::on($exCents);
    }

    /** The GST inside an amount that already includes it. */
    public static function includedIn(int $cents, bool $registered = true): int
    {
        $percent = self::percent();

        return $registered && $percent > 0 ? (int) round($cents * $percent / (100 + $percent)) : 0;
    }

    public static function dollars(int $cents): string
    {
        return '$'.number_format($cents / 100, 2);
    }
}
