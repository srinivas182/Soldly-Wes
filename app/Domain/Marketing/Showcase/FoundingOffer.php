<?php

namespace App\Domain\Marketing\Showcase;

use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Shared\Settings\Settings;

/**
 * The founding-agency offer on the home page (Sprint 52.2): the first agencies keep their launch price for a set
 * number of months. Off until HQ switches it on in Admin → Plans and pricing; places taken are the agencies live
 * on the platform, so the count on the page is always real.
 */
class FoundingOffer
{
    public const ENABLED = 'founding.enabled';

    public const PLACES = 'founding.places';

    public const MONTHS = 'founding.months';

    public function __construct(private readonly Settings $settings) {}

    /** @return array{enabled: bool, places: int, months: int} */
    public function settings(): array
    {
        return [
            'enabled' => (bool) $this->settings->get(self::ENABLED, false),
            'places' => max(1, (int) $this->settings->get(self::PLACES, 10)),
            'months' => max(1, (int) $this->settings->get(self::MONTHS, 24)),
        ];
    }

    /** @param  array{enabled: bool, places: int, months: int}  $data */
    public function save(array $data): void
    {
        $this->settings->set(self::ENABLED, $data['enabled']);
        $this->settings->set(self::PLACES, $data['places']);
        $this->settings->set(self::MONTHS, $data['months']);
    }

    /**
     * What the home page shows, or null when the offer is off or every place is taken.
     *
     * @return array{places: int, taken: int, months: int}|null
     */
    public function forHomePage(): ?array
    {
        $s = $this->settings();
        if (! $s['enabled']) {
            return null;
        }
        $taken = Agency::query()->where('status', AgencyStatus::Active->value)->count();

        return $taken >= $s['places'] ? null : ['places' => $s['places'], 'taken' => $taken, 'months' => $s['months']];
    }
}
