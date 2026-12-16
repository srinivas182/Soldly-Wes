<?php

namespace App\Domain\Shared\Tenancy;

use App\Domain\Agency\Models\Agency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For models owned by one agency (listings, enquiries, jobs and so on).
 *
 * - Queries are limited to the current agency when one is set.
 * - New records take the current agency's id when none is given.
 *
 * @mixin Model
 */
trait BelongsToAgency
{
    public static function bootBelongsToAgency(): void
    {
        static::addGlobalScope(new AgencyScope);

        static::creating(function (Model $model): void {
            $current = app(CurrentAgency::class);

            if ($model->getAttribute('agency_id') === null && $current->has()) {
                $model->setAttribute('agency_id', $current->id());
            }
        });
    }

    /**
     * Sprint 49.2b: removing the agency scope marks the query for the database lock.
     *
     * @param  \Illuminate\Database\Query\Builder  $query
     * @return AgencyBuilder<static>
     */
    public function newEloquentBuilder($query): AgencyBuilder
    {
        /** @var AgencyBuilder<static> $builder */
        $builder = new AgencyBuilder($query);

        return $builder;
    }

    /**
     * @return BelongsTo<Agency, $this>
     */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /**
     * Query across all agencies. Use only in platform-staff or system code.
     *
     * @return Builder<static>
     */
    public static function acrossAgencies(): Builder
    {
        return static::query()->withoutGlobalScope(AgencyScope::class);
    }
}
