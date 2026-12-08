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
