<?php

namespace App\Domain\Agency\Checklist;

use App\Domain\Agency\Models\Agency;
use App\Domain\Shared\Checklist\ChecklistStep;
use Illuminate\Database\Eloquent\Model;

class AgencyLicenceStep implements ChecklistStep
{
    public function key(): string
    {
        return 'licence';
    }

    public function label(): string
    {
        return 'Licence verified';
    }

    public function description(): string
    {
        return 'Add your licence number and state. We verify it before your listings go to the portals.';
    }

    public function actionUrl(): ?string
    {
        return '/agency/setup#licence';
    }

    public function isComplete(Model $subject): bool
    {
        if (! $subject instanceof Agency) {
            return false;
        }

        return $subject->licence_number !== null && $subject->licence_state !== null && $subject->isLicenceVerified();
    }
}
