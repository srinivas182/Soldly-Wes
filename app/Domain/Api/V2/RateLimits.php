<?php

namespace App\Domain\Api\V2;

use App\Domain\Agency\Models\Agency;
use App\Domain\Api\Models\ApiClient;

/**
 * Calls a minute for each partner and agency, raised by plan (Sprint 13 decision 4): Starter 60,
 * Pro 300, Network 1,000. Agencies without a plan yet keep v1's 120; platform partners 1,000;
 * sandboxes 60.
 */
final class RateLimits
{
    public const BY_PLAN = ['starter' => 60, 'pro' => 300, 'network' => 1000];

    public const DEFAULT = 120;

    public static function perMinute(ApiClient $client): int
    {
        if ($client->agency_id === null) {
            return 1000;
        }

        return self::forAgency($client->agency_id);
    }

    private static function forAgency(int $agencyId): int
    {
        $agency = Agency::query()->whereKey($agencyId)->first();
        if ($agency === null) {
            return self::DEFAULT;
        }
        if ($agency->is_sandbox) {
            return 60;
        }
        $slug = $agency->subscription()->with('plan')->first()?->plan?->slug;

        return self::BY_PLAN[$slug ?? ''] ?? self::DEFAULT;
    }
}
