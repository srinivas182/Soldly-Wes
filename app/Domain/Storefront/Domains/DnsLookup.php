<?php

namespace App\Domain\Storefront\Domains;

/**
 * DNS lookups for own-domain checks (Sprint 12.4). Bound in the container so tests can answer
 * with fixed records.
 */
class DnsLookup
{
    /**
     * Values of one record type for a host: A gives IP addresses, CNAME targets and TXT texts.
     *
     * @return list<string>
     */
    public function records(string $host, string $type): array
    {
        $constant = match ($type) {
            'A' => DNS_A,
            'CNAME' => DNS_CNAME,
            'TXT' => DNS_TXT,
            default => throw new \InvalidArgumentException("Unsupported record type {$type}"),
        };
        $records = @dns_get_record($host, $constant);
        if (! is_array($records)) {
            return [];
        }
        $out = [];
        foreach ($records as $r) {
            $value = match ($type) {
                'A' => $r['ip'] ?? null,
                'CNAME' => $r['target'] ?? null,
                default => $r['txt'] ?? null,
            };
            if (is_string($value) && $value !== '') {
                $out[] = $type === 'TXT' ? $value : strtolower(rtrim($value, '.'));
            }
        }

        return $out;
    }
}
