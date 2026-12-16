<?php

namespace App\Domain\Marketing;

/**
 * Where a seller package is published (Sprint 30.2). Agencies set their own prices: HQ's minimum
 * price was removed in Sprint 15C.1 (owner decision, 16 Dec 2026).
 */
class PackageRules
{
    public const CHANNELS = [
        'sre' => 'socialrealestate.ai', // first, and ticked on new packages (Sprint 38.1)
        'rea' => 'realestate.com.au',
        'domain' => 'Domain',
        'website' => 'Our website',
    ];

    /**
     * Keep known channels in a fixed order.
     *
     * @param  array<mixed>  $channels
     * @return list<string>
     */
    public function clean(array $channels): array
    {
        return array_values(array_filter(array_keys(self::CHANNELS), fn (string $c) => in_array($c, $channels, true)));
    }
}
