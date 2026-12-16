<?php

namespace App\Domain\Marketing;

use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\SellerPackage;

/**
 * Sprint 15C.3: on a listing, the jobs its package promises the seller, as the agent's checklist.
 * Ticking a job off is for the agency's own tracking; sellers see the promise on the package card.
 */
class PackageJobs
{
    /** @return array{package: string, level: string, jobs: list<array{key: string, label: string, done: bool}>}|null */
    public function forListing(Listing $listing): ?array
    {
        $package = $this->package($listing);
        if ($package === null) {
            return null;
        }
        $done = (array) ($listing->package_jobs_done ?? []);

        return [
            'package' => $package->name,
            'level' => PackageServices::LEVELS[$package->service_level] ?? $package->service_level,
            'jobs' => array_map(fn (string $j) => ['key' => $j, 'label' => PackageServices::JOBS[$j][0], 'done' => in_array($j, $done, true)], PackageServices::jobs($package)),
        ];
    }

    /** Tick a job on or off. Only jobs the package includes can be ticked. */
    public function mark(Listing $listing, string $job, bool $done): void
    {
        $package = $this->package($listing);
        abort_if($package === null || ! in_array($job, PackageServices::jobs($package), true), 422, 'That job is not part of this listing’s package.');
        $list = array_values(array_diff((array) ($listing->package_jobs_done ?? []), [$job]));
        if ($done) {
            $list[] = $job;
        }
        $listing->forceFill(['package_jobs_done' => PackageServices::clean($list)])->saveQuietly();
    }

    private function package(Listing $listing): ?SellerPackage
    {
        return $listing->seller_package_id === null ? null : SellerPackage::query()->find($listing->seller_package_id);
    }
}
