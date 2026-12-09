<?php

namespace App\Domain\Marketplace;

use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Marketplace\Models\HelpTask;

/**
 * What an agency can see of a private seller's listing while it is booked for a Get Help task
 * (Sprint 10.3): the inspections for an open home, the offers room to negotiate, the legal page
 * for paperwork. Access lasts only while the task is booked, and agents see only their own jobs.
 */
class HelpAccess
{
    /**
     * @return list<int>
     */
    public function listingIds(int $agencyId, ?int $userId, string $scope): array
    {
        $types = array_keys(array_filter((array) config('marketplace.tasks'), fn (array $t) => in_array($scope, (array) ($t['access'] ?? []), true)));
        if ($types === []) {
            return [];
        }
        $query = HelpTask::query()->where('agency_id', $agencyId)->where('status', 'booked')->whereIn('task_type', $types)->whereNotNull('listing_id');
        if ($userId !== null) {
            $query->whereIn('agent_profile_id', AgentProfile::acrossAgencies()->where('agency_id', $agencyId)->where('user_id', $userId)->select('id'));
        }

        return array_values(array_map('intval', $query->pluck('listing_id')->unique()->all()));
    }
}
