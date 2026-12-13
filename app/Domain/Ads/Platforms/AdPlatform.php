<?php

namespace App\Domain\Ads\Platforms;

use App\Domain\Ads\AdCampaign;

/** An ad platform (Sprint 33.8). Credentials are Soldly's own account, or the agency's when connected. */
interface AdPlatform
{
    public function key(): string;

    /** @param  array<string, string>  $account */
    public function configured(array $account): bool;

    /**
     * Creates and starts the ad. Returns the platform's ids.
     *
     * @param  array<string, string>  $account
     * @param  array{landing: string, images: array<string, string>, emails: list<string>}  $extra  images are base64 JPEGs by size
     * @return array<string, string>
     */
    public function launch(AdCampaign $ad, array $account, array $extra): array;

    /** @param  array<string, string>  $account */
    public function setRunning(AdCampaign $ad, array $account, bool $running): void;

    /**
     * Figures so far.
     *
     * @param  array<string, string>  $account
     * @return array{reach: int, impressions: int, clicks: int, spend_cents: int}
     */
    public function insights(AdCampaign $ad, array $account): array;
}
