<?php

namespace App\Domain\Rental\Handoff;

/** A property management system an approved tenancy can be handed to (Sprint 17.4). */
interface TenancyProvider
{
    public function key(): string;

    public function name(): string;

    /** True once SoldSolo has partner access (credentials set). */
    public function available(): bool;

    /**
     * Create the tenant and tenancy. Returns the provider's id for it.
     *
     * @param  array<string, mixed>  $tenancy  from TenancyHandoffs::payload()
     *
     * @throws \RuntimeException with a plain reason when the provider refuses it
     */
    public function send(array $tenancy): string;
}
