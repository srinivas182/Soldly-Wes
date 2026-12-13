<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Old addresses and where they now live (Sprint 32.3), from SOLDLY_LEGACY_HOSTS:
 * "soldsolo.com.au=soldly.com.au,homes.soldsolo.com.au=homes.soldly.com.au". An entry starting
 * with a dot maps every host under it, e.g. ".soldsolo.com.au=.soldly.com.au" for storefronts.
 */
class LegacyHosts
{
    /** @return array<string, string> */
    public function map(): array
    {
        $map = [];
        foreach (array_filter(array_map('trim', explode(',', (string) config('soldly.domains.legacy_hosts', '')))) as $pair) {
            [$from, $to] = array_pad(array_map(fn (string $h) => Str::lower(trim($h)), explode('=', $pair, 2)), 2, '');
            if ($from !== '' && $to !== '') {
                $map[$from] = $to;
            }
        }

        return $map;
    }

    /** The new host for an old one, or null when the host isn't an old address. */
    public function target(string $host): ?string
    {
        $host = Str::lower(rtrim($host, '.'));
        $map = $this->map();
        if (isset($map[$host])) {
            return $map[$host];
        }
        if (Str::startsWith($host, 'www.') && isset($map[Str::after($host, 'www.')])) {
            return $map[Str::after($host, 'www.')];
        }
        foreach ($map as $from => $to) {
            if (Str::startsWith($from, '.') && Str::endsWith($host, $from)) {
                return Str::beforeLast($host, $from).$to;
            }
        }

        return null;
    }

    /** Old addresses still need certificates while they redirect. */
    public function isLegacy(string $host): bool
    {
        return $this->target($host) !== null;
    }
}
