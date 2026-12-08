<?php

namespace App\Domain\Shared\Checklist;

use Illuminate\Database\Eloquent\Model;

/**
 * One step of a setup checklist. Steps check themselves against live data, so nobody has to
 * tick them off by hand.
 */
interface ChecklistStep
{
    public function key(): string;

    public function label(): string;

    public function description(): string;

    /** Where to go to complete the step, or null when the page is not available yet. */
    public function actionUrl(): ?string;

    public function isComplete(Model $subject): bool;
}
