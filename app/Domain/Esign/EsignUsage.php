<?php

namespace App\Domain\Esign;

use App\Domain\Billing\Usage\MeteredUsage;

/**
 * Documents sent for electronic signing. Agencies have a monthly allowance by plan and pay per
 * document beyond it; private sellers have it in the Plus and Assisted packages, or buy the
 * e-signing add-on (Sprint 8 decision 5).
 */
class EsignUsage extends MeteredUsage
{
    public const CHANNEL = 'esign';

    protected function channel(): string
    {
        return self::CHANNEL;
    }

    protected function settingsKey(): string
    {
        return 'esign';
    }

    protected function slug(): string
    {
        return 'esign';
    }

    protected function defaultPriceCents(): int
    {
        return 990;
    }

    protected function invoiceText(int $allowance, int $over, string $period): string
    {
        return "Documents sent for signing beyond your plan's {$allowance} ({$period}): {$over} documents";
    }
}
