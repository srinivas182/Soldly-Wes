<?php

namespace App\Domain\Feeds\Writers;

use App\Domain\Agency\Models\Agency;
use App\Domain\Api\V2\ApiV2;
use App\Domain\Listing\Models\Listing;

/** JSON in the API v2 listing shape, for systems that would rather not parse XML. */
class JsonWriter implements FeedWriter
{
    public function __construct(private readonly ApiV2 $v2) {}

    public function write(array $listings, Agency $agency): string
    {
        return (string) json_encode([
            'generated_at' => now()->toIso8601String(),
            'agency' => $agency->name,
            'count' => count($listings),
            'listings' => array_map(fn (Listing $l) => $this->v2->listing($l, ['listings:read', 'listings:sold']), $listings),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    public function problems(Listing $listing): array
    {
        return [];
    }
}
