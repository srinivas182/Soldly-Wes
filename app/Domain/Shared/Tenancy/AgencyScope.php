<?php

namespace App\Domain\Shared\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Limits agency-owned records to the agency the request is acting for.
 */
class AgencyScope implements Scope
{
    /**
     * Marks a statement as deliberately across agencies (Sprint 49.2b). The database lock lets marked
     * statements through; everything else in an agency's request only sees that agency's rows.
     */
    public const ACROSS = '/* soldly:across-agencies */';

    /**
     * Marks a query (Eloquent or plain DB::table) as deliberately across agencies.
     *
     * @template TBuilder of \Illuminate\Database\Eloquent\Builder<\Illuminate\Database\Eloquent\Model>|\Illuminate\Database\Query\Builder
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    public static function markAcross(Builder|\Illuminate\Database\Query\Builder $query): Builder|\Illuminate\Database\Query\Builder
    {
        $base = $query instanceof Builder ? $query->getQuery() : $query;
        foreach ($base->wheres as $where) {
            if (($where['type'] ?? null) === 'raw' && ($where['sql'] ?? null) === 'true '.self::ACROSS) {
                return $query;
            }
        }
        $base->whereRaw('true '.self::ACROSS);

        return $query;
    }

    /**
     * @param  Builder<Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        $current = app(CurrentAgency::class);

        if ($current->has()) {
            $builder->where($model->qualifyColumn('agency_id'), $current->id());
        }
    }
}
