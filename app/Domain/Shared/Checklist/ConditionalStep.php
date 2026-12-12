<?php

namespace App\Domain\Shared\Checklist;

use Illuminate\Database\Eloquent\Model;

/** A step that only some subjects have, left out (not ticked) for the rest (Sprint 23.3). */
interface ConditionalStep extends ChecklistStep
{
    public function appliesTo(Model $subject): bool;
}
