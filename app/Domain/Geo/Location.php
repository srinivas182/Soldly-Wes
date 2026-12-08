<?php

namespace App\Domain\Geo;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Location helpers that use PostGIS when the table has a `location` column, and plain
 * latitude/longitude maths otherwise (for SQLite in local tests).
 */
class Location
{
    /** @var array<string, bool> */
    private static array $hasColumn = [];

    public static function hasLocationColumn(string $table): bool
    {
        if (DB::getDriverName() !== 'pgsql') {
            return false;
        }

        return self::$hasColumn[$table] ??= Schema::hasColumn($table, 'location');
    }

    /** Keep the PostGIS point in step with latitude and longitude. */
    public static function sync(string $table, int $id, ?string $latitude, ?string $longitude): void
    {
        if (! self::hasLocationColumn($table)) {
            return;
        }

        if ($latitude === null || $longitude === null) {
            DB::table($table)->where('id', $id)->update(['location' => null]);

            return;
        }

        DB::update(
            "update {$table} set location = ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography where id = ?",
            [(float) $longitude, (float) $latitude, $id],
        );
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function whereWithin(Builder $query, float $latitude, float $longitude, float $kilometres): void
    {
        $table = $query->getModel()->getTable();

        if (self::hasLocationColumn($table)) {
            $query->whereRaw(
                "ST_DWithin({$table}.location, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?)",
                [$longitude, $latitude, $kilometres * 1000],
            );

            return;
        }

        // Bounding box: about 111 km per degree of latitude.
        $latDelta = $kilometres / 111.0;
        $lngDelta = $kilometres / (111.0 * max(cos(deg2rad($latitude)), 0.01));

        $query->whereBetween("{$table}.latitude", [$latitude - $latDelta, $latitude + $latDelta])
            ->whereBetween("{$table}.longitude", [$longitude - $lngDelta, $longitude + $lngDelta]);
    }

    /** For tests: forget cached column checks after schema changes. */
    public static function flush(): void
    {
        self::$hasColumn = [];
    }
}
