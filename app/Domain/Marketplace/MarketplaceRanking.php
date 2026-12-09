<?php

namespace App\Domain\Marketplace;

use App\Domain\Geo\Models\Suburb;
use App\Domain\Marketplace\Models\AgencyMarketplace;
use App\Domain\Marketplace\Models\AgencyService;

/**
 * The published ranking for a task in a suburb. Out of 100: distance, rating (with fewer than five
 * reviews pulled towards the average), how fast and how often the agency accepts, how often it
 * finishes what it accepts, and price against the other agencies' prices for the task. No agency
 * can pay to rank higher. New agencies (fewer than five jobs) get a fair turn at third place.
 */
class MarketplaceRanking
{
    public function __construct(private readonly MarketplaceDirectory $directory, private readonly AgencyStats $stats) {}

    /**
     * @return list<array{marketplace: AgencyMarketplace, service: AgencyService, distance: float, score: float, parts: array<string, float>, stats: array<string, mixed>}>
     */
    public function rank(Suburb $suburb, string $taskType, bool $needsPayments = true): array
    {
        $rows = [];
        foreach ($this->directory->eligible($suburb, $taskType) as $marketplace) {
            $service = $this->directory->service($marketplace->agency_id, $taskType);
            if ($service === null) {
                continue;
            }
            if ($needsPayments && ! ($marketplace->agency->storefront?->paymentAccount?->charges_enabled ?? false)) {
                continue;
            }
            $rows[] = ['marketplace' => $marketplace, 'service' => $service, 'distance' => (float) $this->directory->distanceKm($marketplace, $suburb)];
        }
        if ($rows === []) {
            return [];
        }

        $prices = array_map(fn ($r) => $r['service']->price_cents, $rows);
        sort($prices);
        $median = $prices[intdiv(count($prices), 2)];
        $w = (array) config('marketplace.ranking');
        $clamp = fn (float $v) => max(0.0, min(1.0, $v));

        foreach ($rows as &$row) {
            $stats = $this->stats->for($row['marketplace']->agency_id);
            $prior = (float) $w['rating_prior'];
            $k = (float) $w['rating_prior_weight'];
            $rating = $stats['rating'] === null ? $prior : (($stats['rating'] * $stats['reviews']) + $prior * $k) / ($stats['reviews'] + $k);
            $parts = [
                'distance' => $clamp(1 - $row['distance'] / 30) * $w['distance'],
                'rating' => $clamp(($rating - 3) / 2) * $w['rating'],
                'response' => ($stats['response_minutes'] === null ? 0.7 : $clamp(1 - ($stats['response_minutes'] - 60) / 420)) * ($stats['accepted'] ?? 0.9) * $w['response'],
                'completion' => ($stats['completion'] ?? 0.8) * $w['completion'],
                'price' => $clamp(1 - max(0, $row['service']->price_cents - $median) / max(1, $median)) * $w['price'],
            ];
            $row['parts'] = array_map(fn ($v) => round($v, 1), $parts);
            $row['score'] = round(array_sum($parts), 1);
            $row['stats'] = $stats;
        }
        unset($row);

        usort($rows, fn ($a, $b) => [$b['score'], $a['service']->price_cents, $a['marketplace']->agency_id] <=> [$a['score'], $b['service']->price_cents, $b['marketplace']->agency_id]);

        // A fair turn at third place for new agencies: they rotate through it day by day.
        $places = (int) config('marketplace.shortlist', 3);
        $newcomers = array_values(array_filter(array_slice($rows, $places - 1), fn ($r) => $r['stats']['jobs'] < (int) $w['new_agency_jobs']));
        if (count($rows) > $places && $newcomers !== [] && $rows[$places - 1]['stats']['jobs'] >= (int) $w['new_agency_jobs']) {
            $pick = $newcomers[(int) now()->dayOfYear % count($newcomers)];
            $rows = array_values(array_filter($rows, fn ($r) => $r !== $pick));
            array_splice($rows, $places - 1, 0, [$pick]);
        }

        return $rows;
    }

    /** "Why these three?": the formula in plain words. */
    public static function explanation(): string
    {
        $w = (array) config('marketplace.ranking');

        return "Agencies are ranked out of 100: distance ({$w['distance']}), rating ({$w['rating']}, and with fewer than {$w['rating_prior_weight']} reviews it counts as close to average), "
            ."how fast and how often they accept jobs ({$w['response']}), how often they finish what they accept ({$w['completion']}), and price compared with other local agencies ({$w['price']}). "
            .'No agency can pay to rank higher. New agencies take turns at third place until they have done '.$w['new_agency_jobs'].' jobs.';
    }
}
