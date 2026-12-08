<?php

namespace App\Domain\Geo;

use App\Domain\Geo\Models\Suburb;

/**
 * Suburbs whose centre is within a distance of another suburb's centre. Uses a bounding box in
 * the database, then the exact great-circle distance, so it works on PostgreSQL and SQLite.
 */
class NearbySuburbs
{
    /**
     * @return list<int> including the suburb itself
     */
    public function ids(Suburb $suburb, float $km = 5.0): array
    {
        if ($suburb->latitude === null || $suburb->longitude === null) {
            return [$suburb->id];
        }

        $lat = (float) $suburb->latitude;
        $lng = (float) $suburb->longitude;
        $dLat = $km / 111.0;
        $dLng = $km / (111.0 * max(0.1, cos(deg2rad($lat))));

        $ids = [$suburb->id];

        Suburb::query()
            ->whereBetween('latitude', [$lat - $dLat, $lat + $dLat])
            ->whereBetween('longitude', [$lng - $dLng, $lng + $dLng])
            ->where('id', '!=', $suburb->id)
            ->get(['id', 'latitude', 'longitude'])
            ->each(function (Suburb $other) use ($lat, $lng, $km, &$ids): void {
                if ($this->distance($lat, $lng, (float) $other->latitude, (float) $other->longitude) <= $km) {
                    $ids[] = $other->id;
                }
            });

        return $ids;
    }

    public function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371.0 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
