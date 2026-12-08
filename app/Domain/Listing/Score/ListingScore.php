<?php

namespace App\Domain\Listing\Score;

use App\Domain\Ai\WordingChecks;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Media\PhotoCoach;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;

/**
 * The Listing Score: how complete and buyer-ready a listing is, out of 100, and the one change
 * that would improve it most. It guides; it never blocks a submission.
 *
 * Required details 30, photos 25, words 20, price guide 10, floor plan 10, features 5.
 */
class ListingScore
{
    public function __construct(private readonly WordingChecks $wording, private readonly PhotoCoach $coach) {}

    /**
     * @return array{score: int, parts: list<array{key: string, label: string, points: int, max: int, tip: string|null}>, next: array{tip: string, gain: int}|null}
     */
    public function for(Listing $listing): array
    {
        $parts = [
            $this->details($listing),
            $this->photos($listing),
            $this->words($listing),
            $this->price($listing),
            $this->floorPlan($listing),
            $this->features($listing),
        ];

        $score = (int) array_sum(array_column($parts, 'points'));
        $next = null;
        foreach ($parts as $part) {
            $gain = $part['max'] - $part['points'];
            if ($gain > 0 && $part['tip'] !== null && ($next === null || $gain > $next['gain'])) {
                $next = ['tip' => $part['tip'], 'gain' => $gain];
            }
        }

        return ['score' => $score, 'parts' => $parts, 'next' => $next];
    }

    /** Recalculate and store the score (used for sorting and dashboards). */
    public function refresh(Listing $listing): int
    {
        return $this->store($listing, $this->for($listing))['score'];
    }

    /**
     * Keep the stored score in step with a result just worked out.
     *
     * @param  array{score: int, parts: list<array{key: string, label: string, points: int, max: int, tip: string|null}>, next: array{tip: string, gain: int}|null}  $result
     * @return array{score: int, parts: list<array{key: string, label: string, points: int, max: int, tip: string|null}>, next: array{tip: string, gain: int}|null}
     */
    public function store(Listing $listing, array $result): array
    {
        if ($listing->exists && $listing->listing_score !== $result['score']) {
            $listing->forceFill(['listing_score' => $result['score']])->saveQuietly();
        }

        return $result;
    }

    /**
     * @return array{key: string, label: string, points: int, max: int, tip: string|null}
     */
    private function details(Listing $listing): array
    {
        $required = [
            'street address' => filled($listing->street_name),
            'headline' => filled($listing->headline),
            'description' => mb_strlen(trim((string) $listing->description)) >= 80,
        ];
        if ($listing->category === PropertyCategory::Residential) {
            $required['bedrooms'] = $listing->bedrooms !== null;
            $required['bathrooms'] = $listing->bathrooms !== null;
        }
        if (in_array($listing->category, [PropertyCategory::Land, PropertyCategory::Rural], true)) {
            $required['land size'] = $listing->land_area !== null;
        }
        if ($listing->category === PropertyCategory::Business) {
            $required['type of business'] = filled($listing->business_details['business_type'] ?? null);
        }

        $missing = array_keys(array_filter($required, fn (bool $ok) => ! $ok));
        $points = (int) round(30 * (count($required) - count($missing)) / count($required));

        return $this->part('details', 'Required details', $points, 30, $missing === [] ? null : 'Add the '.$missing[0]);
    }

    /**
     * @return array{key: string, label: string, points: int, max: int, tip: string|null}
     */
    private function photos(Listing $listing): array
    {
        $photos = $listing->media()->where('type', MediaType::Photo->value)->get();
        $count = $photos->count();
        $good = $photos->filter(fn (ListingMedia $p) => ($p->checks ?? []) === [])->count();
        $hasCover = $photos->contains(fn (ListingMedia $p) => $p->is_hero);

        // The rooms buyers expect. Until photos are labelled (coaching off or still running), the
        // number of photos stands in for variety.
        $expected = $this->coach->expected($listing);
        $have = $photos->pluck('room')->filter()->unique()->all();
        $missing = array_values(array_diff($expected, $have));
        $variety = $have === [] ? min($count, 5) / 5 : (count($expected) - count($missing)) / max(1, count($expected));

        $points = (int) round(min($count, 10) / 10 * 12) // number of photos, up to 10
            + ($hasCover ? 3 : 0)
            + (int) round(min($good, 5) / 5 * 5)          // photos without warnings
            + (int) round($variety * 5);                  // the rooms buyers expect

        $tip = match (true) {
            $count === 0 => 'Add photos: listings with photos get far more enquiries',
            $have !== [] && $missing !== [] => 'Add a photo of '.(PhotoCoach::SHOT_NAMES[$missing[0]] ?? 'each main room').': buyers expect one',
            $count < 10 => 'Add '.(10 - $count).' more photo'.(10 - $count === 1 ? '' : 's').': living areas, kitchen, bedrooms, bathroom and outside',
            $good < 5 => 'Replace or fix the photos with warnings',
            default => null,
        };

        return $this->part('photos', 'Photos', min(25, $points), 25, $tip);
    }

    /**
     * @return array{key: string, label: string, points: int, max: int, tip: string|null}
     */
    private function words(Listing $listing): array
    {
        $words = str_word_count(strip_tags((string) $listing->description));
        $length = $words >= 150 ? 8 : (int) round($words / 150 * 8);
        $issues = $this->wording->check($listing->headline."\n".$listing->description, $listing);
        $points = (filled($listing->headline) ? 4 : 0) + $length + ($issues === [] && $words > 0 ? 8 : 0);

        $tip = match (true) {
            blank($listing->headline) => 'Add a headline (the AI writer can suggest three)',
            $words < 150 => 'Write a fuller description, at least 150 words (the AI writer can help)',
            $issues !== [] => 'Fix the wording flagged under the description',
            default => null,
        };

        return $this->part('words', 'Headline and description', $points, 20, $tip);
    }

    /**
     * @return array{key: string, label: string, points: int, max: int, tip: string|null}
     */
    private function price(Listing $listing): array
    {
        if ($listing->listing_type === ListingType::Rental) {
            return $this->part('price', 'Rent', $listing->rent_per_week !== null ? 10 : 0, 10, $listing->rent_per_week === null ? 'Add the rent per week' : null);
        }

        $points = $listing->price_min !== null ? 10 : (filled($listing->price_display) ? 5 : 0);

        return $this->part('price', 'Price guide', $points, 10, $points < 10 ? 'Add a price guide (it can stay hidden; buyers searching by price will still find you)' : null);
    }

    /**
     * @return array{key: string, label: string, points: int, max: int, tip: string|null}
     */
    private function floorPlan(Listing $listing): array
    {
        if (in_array($listing->category, [PropertyCategory::Land, PropertyCategory::Business], true)) {
            return $this->part('floor_plan', 'Floor plan', 10, 10, null); // not expected
        }
        $has = $listing->media()->where('type', MediaType::FloorPlan->value)->exists();

        return $this->part('floor_plan', 'Floor plan', $has ? 10 : 0, 10, $has ? null : 'Add a floor plan: buyers look for one first');
    }

    /**
     * @return array{key: string, label: string, points: int, max: int, tip: string|null}
     */
    private function features(Listing $listing): array
    {
        if (in_array($listing->category, [PropertyCategory::Land, PropertyCategory::Business], true)) {
            return $this->part('features', 'Features', 5, 5, null);
        }
        $count = count($listing->features ?? []);
        $points = $count >= 3 ? 5 : ($count > 0 ? 3 : 0);

        return $this->part('features', 'Features', $points, 5, $points < 5 ? 'Tick at least 3 features (they show as icons on the portals)' : null);
    }

    /**
     * @return array{key: string, label: string, points: int, max: int, tip: string|null}
     */
    private function part(string $key, string $label, int $points, int $max, ?string $tip): array
    {
        return ['key' => $key, 'label' => $label, 'points' => max(0, min($max, $points)), 'max' => $max, 'tip' => $tip];
    }
}
