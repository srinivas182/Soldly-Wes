<?php

namespace App\Domain\Shared\Outbox;

use Illuminate\Support\Facades\DB;

/**
 * Wraps save and delete in a database transaction, so outbox events recorded in model
 * events are committed together with the change, or not at all.
 */
trait SavesInTransaction
{
    /**
     * @param  array<string, mixed>  $options
     */
    public function save(array $options = []): bool
    {
        return DB::transaction(fn (): bool => parent::save($options));
    }

    public function delete(): ?bool
    {
        return DB::transaction(fn (): ?bool => parent::delete());
    }
}
