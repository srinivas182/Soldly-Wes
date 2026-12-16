<?php

namespace App\Domain\Shared\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Query builder for agency-owned models (Sprint 49.2b). Removing the agency scope marks the query as
 * deliberately across agencies, so the database lock (AgencyLock) lets it through.
 *
 * @template TModel of Model
 *
 * @extends Builder<TModel>
 */
class AgencyBuilder extends Builder
{
    /**
     * @param  Scope|string  $scope
     * @return $this
     */
    public function withoutGlobalScope($scope)
    {
        parent::withoutGlobalScope($scope);
        if ($scope === AgencyScope::class || $scope instanceof AgencyScope) {
            AgencyScope::markAcross($this);
        }

        return $this;
    }

    /**
     * @param  array<int, Scope|string>|null  $scopes
     * @return $this
     */
    public function withoutGlobalScopes(?array $scopes = null)
    {
        parent::withoutGlobalScopes($scopes);
        if ($scopes === null || in_array(AgencyScope::class, $scopes, true)) {
            AgencyScope::markAcross($this);
        }

        return $this;
    }
}
