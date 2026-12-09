<?php

namespace App\Domain\Marketplace;

/**
 * An agency's Get Help record: jobs done, rating with its count and usual response time. Sprint
 * 10.1 has no jobs yet; bookings (10.2) and reviews (10.4) fill these in.
 */
class AgencyStats
{
    /**
     * @return array{jobs: int, rating: float|null, reviews: int, response_minutes: int|null, response_label: string|null, completion: float|null, accepted: float|null}
     */
    public function for(int $agencyId): array
    {
        return ['jobs' => 0, 'rating' => null, 'reviews' => 0, 'response_minutes' => null, 'response_label' => null, 'completion' => null, 'accepted' => null];
    }
}
