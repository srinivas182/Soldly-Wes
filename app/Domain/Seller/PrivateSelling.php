<?php

namespace App\Domain\Seller;

use App\Support\Brand;

/**
 * Whether Soldly sells to home owners directly (owner, 29 Dec 2026: private selling is fully with Soldly). While it
 * is closed, the private seller pages, tab and choice stay hidden and no new seller orders are taken.
 */
class PrivateSelling
{
    /** What an agency or solo agent is told about private-sale packages (Sprint 69.4). */
    public static function agencyNote(): string
    {
        return 'Private selling is now run by '.Brand::name().'. Agencies and solo agents don’t sell private-sale packages, so we never compete with you. When a home owner who sells privately asks for help, verified agencies nearby are told, and the first to accept is connected.';
    }

    public function open(): bool
    {
        return (bool) config('soldly.hq_private_sales');
    }
}
