<?php

namespace App\Domain\Feeds\Writers;

use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Models\Listing;

/** Turns a feed's listings into one complete file (Sprint 13.3). */
interface FeedWriter
{
    /**
     * @param  list<Listing>  $listings
     */
    public function write(array $listings, Agency $agency): string;

    /**
     * Why a listing can't go in this format, beyond the common checks.
     *
     * @return list<string>
     */
    public function problems(Listing $listing): array;
}
