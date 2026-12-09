<?php

namespace App\Domain\Feeds\Writers;

use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Models\Listing;
use App\Domain\Syndication\Reaxml\ReaxmlExporter;

/** REAXML, exactly as the portals get it. */
class ReaxmlWriter implements FeedWriter
{
    public function __construct(private readonly ReaxmlExporter $reaxml) {}

    public function write(array $listings, Agency $agency): string
    {
        return $this->reaxml->document($listings, $agency->slug);
    }

    public function problems(Listing $listing): array
    {
        return [];
    }
}
