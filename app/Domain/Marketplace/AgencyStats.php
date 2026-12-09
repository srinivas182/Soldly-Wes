<?php

namespace App\Domain\Marketplace;

use App\Domain\Marketplace\Models\AgencyReview;
use App\Domain\Marketplace\Models\HelpTask;
use App\Domain\Marketplace\Models\HelpTaskOffer;
use Illuminate\Support\Facades\Cache;

/**
 * An agency's Get Help record, from its own jobs: jobs done, how fast and how often it accepts,
 * how often it finishes what it accepts, and its rating from verified reviews, always with the count.
 * Cached for ten minutes.
 */
class AgencyStats
{
    /**
     * @return array{jobs: int, rating: float|null, reviews: int, response_minutes: int|null, response_label: string|null, completion: float|null, accepted: float|null}
     */
    public function for(int $agencyId): array
    {
        return Cache::remember("agency-stats:{$agencyId}", 600, fn () => $this->compute($agencyId));
    }

    public function forget(int $agencyId): void
    {
        Cache::forget("agency-stats:{$agencyId}");
    }

    /**
     * @return array{jobs: int, rating: float|null, reviews: int, response_minutes: int|null, response_label: string|null, completion: float|null, accepted: float|null}
     */
    private function compute(int $agencyId): array
    {
        $offers = HelpTaskOffer::query()->where('agency_id', $agencyId)->whereNotNull('offered_at')->whereIn('response', ['accepted', 'declined', 'missed'])->get(['response', 'offered_at', 'responded_at']);
        $answered = $offers->whereIn('response', ['accepted', 'declined'])->filter(fn ($o) => $o->responded_at !== null)
            ->map(fn ($o) => (int) $o->offered_at?->diffInMinutes($o->responded_at))->sort()->values();
        $median = $answered->isEmpty() ? null : (int) $answered[intdiv($answered->count(), 2)];

        $jobs = HelpTask::query()->where('agency_id', $agencyId)->where('status', 'confirmed')->count();
        $agencyCancelled = HelpTask::query()->where('agency_id', $agencyId)->where('cancelled_by', 'agency')->count();
        [$rating, $reviews] = $this->rating($agencyId);

        return [
            'jobs' => $jobs,
            'rating' => $rating,
            'reviews' => $reviews,
            'response_minutes' => $median,
            'response_label' => $median === null ? null : ($median < 60 ? max(1, $median).' minutes' : (intdiv($median, 60) === 1 ? 'an hour' : intdiv($median, 60).' hours')),
            'completion' => ($jobs + $agencyCancelled) === 0 ? null : round($jobs / ($jobs + $agencyCancelled), 3),
            'accepted' => $offers->isEmpty() ? null : round($offers->where('response', 'accepted')->count() / $offers->count(), 3),
        ];
    }

    /**
     * @return array{0: float|null, 1: int}
     */
    protected function rating(int $agencyId): array
    {
        $row = AgencyReview::query()->where('agency_id', $agencyId)->whereIn('status', ['live', 'reported'])->selectRaw('avg(stars) as avg, count(*) as n')->first();
        $count = (int) ($row->n ?? 0);

        return [$count === 0 ? null : round((float) $row->avg, 1), $count];
    }
}
