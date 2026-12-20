<?php

namespace App\Domain\Agency\Checklist;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\Office;
use App\Domain\Shared\Checklist\ChecklistStep;
use Illuminate\Database\Eloquent\Model;

class HeadOfficeStep implements ChecklistStep
{
    public function key(): string
    {
        return 'office';
    }

    public function label(): string
    {
        return 'Head office';
    }

    public function description(): string
    {
        return 'Add your head office address.';
    }

    public function actionUrl(): ?string
    {
        return '/agency/setup#offices'; // a link on every step (Sprint 48.22)
    }

    public function isComplete(Model $subject): bool
    {
        if (! $subject instanceof Agency) {
            return false;
        }

        return Office::acrossAgencies()->where('agency_id', $subject->id)->where('is_head_office', true)->exists();
    }
}
