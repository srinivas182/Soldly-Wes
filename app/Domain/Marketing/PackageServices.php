<?php

namespace App\Domain\Marketing;

use App\Domain\Marketing\Models\SellerPackage;

/**
 * Sprint 15C.2: who does the work in a package. "You sell it": the agency lists and markets, the
 * seller runs inspections and talks to buyers. "Agent-assisted": the seller gets the jobs the agency
 * ticks. "Agent sells it": the agent does every job. Sellers see the jobs as plain lines.
 */
final class PackageServices
{
    public const LEVELS = [
        'diy' => 'You sell it',
        'assisted' => 'Agent-assisted',
        'full' => 'Agent sells it',
    ];

    /** Each job: what the agency ticks, and the line the seller reads. */
    public const JOBS = [
        'appraisal' => ['Price appraisal', 'Your agent gives you a price appraisal'],
        'photos' => ['Professional photos', 'Professional photos of your home'],
        'copy' => ['Write the ad', 'Your agent writes the ad'],
        'open_homes' => ['Host open homes', 'Your agent hosts the open homes'],
        'private_inspections' => ['Host private inspections', 'Your agent shows buyers through at private inspections'],
        'follow_up' => ['Follow up buyers', 'Your agent follows up every buyer'],
        'negotiate' => ['Negotiate offers', 'Your agent negotiates the offers for you'],
        'contract' => ['Prepare the contract', 'Your agent prepares the contract of sale'],
        'settlement' => ['See it through to settlement', 'Your agent sees the sale through to settlement'],
    ];

    /** Jobs where the agent runs inspections (the agency then manages inspection times, 15C.3). */
    public const INSPECTION_JOBS = ['open_homes', 'private_inspections'];

    /** @return list<string> the jobs this package includes, in the fixed order */
    public static function jobs(SellerPackage $package): array
    {
        return match ($package->service_level ?? 'assisted') {
            'full' => array_keys(self::JOBS),
            'diy' => [],
            default => self::clean((array) ($package->agent_jobs ?? [])),
        };
    }

    /**
     * @param  array<mixed>  $jobs
     * @return list<string>
     */
    public static function clean(array $jobs): array
    {
        return array_values(array_filter(array_keys(self::JOBS), fn (string $j) => in_array($j, $jobs, true)));
    }

    /** @return list<string> what the seller reads on the package card */
    public static function sellerLines(SellerPackage $package): array
    {
        if ($package->is_addon) {
            return [];
        }
        if (($package->service_level ?? 'assisted') === 'diy') {
            // Only for agencies' own packages: Soldly's own say this in their own words already.
            return $package->storefront_id === null ? [] : ['You run the inspections and talk to buyers; we list and market your home'];
        }

        return array_map(fn (string $j) => self::JOBS[$j][1], self::jobs($package));
    }

    public static function agentRunsInspections(SellerPackage $package): bool
    {
        return array_intersect(self::jobs($package), self::INSPECTION_JOBS) !== [];
    }
}
