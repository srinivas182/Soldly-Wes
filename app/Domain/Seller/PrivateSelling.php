<?php

namespace App\Domain\Seller;

/**
 * Whether Soldly sells to home owners directly (owner, 29 Dec 2026: private selling is fully with Soldly). While it
 * is closed, the private seller pages, tab and choice stay hidden and no new seller orders are taken.
 */
class PrivateSelling
{
    public function open(): bool
    {
        return (bool) config('soldly.hq_private_sales');
    }
}
