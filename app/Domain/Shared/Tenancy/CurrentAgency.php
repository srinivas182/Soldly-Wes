<?php

namespace App\Domain\Shared\Tenancy;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;

/**
 * Holds the agency the current request is acting for.
 *
 * Set by the SetCurrentAgency middleware for signed-in agency members. When it is empty,
 * agency-owned models are not filtered (console, queues and platform staff), so code that runs
 * outside an agency context must filter by agency explicitly.
 */
class CurrentAgency
{
    private ?Agency $agency = null;

    private ?AgencyRole $role = null;

    public function set(?Agency $agency, ?AgencyRole $role = null): void
    {
        $this->agency = $agency;
        $this->role = $agency === null ? null : $role;
    }

    public function get(): ?Agency
    {
        return $this->agency;
    }

    public function id(): ?int
    {
        return $this->agency?->id;
    }

    public function role(): ?AgencyRole
    {
        return $this->role;
    }

    public function has(): bool
    {
        return $this->agency !== null;
    }

    public function clear(): void
    {
        $this->set(null);
    }

    /**
     * Run a callback acting as the given agency, then restore the previous context.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function actingAs(Agency $agency, callable $callback, ?AgencyRole $role = null): mixed
    {
        $previousAgency = $this->agency;
        $previousRole = $this->role;
        $this->set($agency, $role);

        try {
            return $callback();
        } finally {
            $this->set($previousAgency, $previousRole);
        }
    }
}
