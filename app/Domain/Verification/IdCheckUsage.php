<?php

namespace App\Domain\Verification;

use App\Domain\Billing\Usage\MeteredUsage;

/**
 * Buyer ID checks are free for buyers. Each one counts against the listing owner's plan: agencies
 * have a monthly allowance and pay per check beyond it; private sales are included in the package.
 */
class IdCheckUsage extends MeteredUsage
{
    public const CHANNEL = 'id_check';

    protected function channel(): string
    {
        return self::CHANNEL;
    }

    protected function settingsKey(): string
    {
        return 'id_checks';
    }

    protected function slug(): string
    {
        return 'id-checks';
    }

    protected function defaultPriceCents(): int
    {
        return 250;
    }

    protected function invoiceText(int $allowance, int $over, string $period): string
    {
        return "Buyer ID checks beyond your plan's {$allowance} ({$period}): {$over} checks";
    }
}
