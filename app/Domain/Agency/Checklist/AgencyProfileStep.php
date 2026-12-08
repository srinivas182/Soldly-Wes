<?php

namespace App\Domain\Agency\Checklist;

use App\Domain\Agency\Models\Agency;
use App\Domain\Shared\Checklist\ChecklistStep;
use Illuminate\Database\Eloquent\Model;

class AgencyProfileStep implements ChecklistStep
{
    public function key(): string
    {
        return 'profile';
    }

    public function label(): string
    {
        return 'Agency details';
    }

    public function description(): string
    {
        return 'Add your agency name, email and phone number.';
    }

    public function actionUrl(): ?string
    {
        return '/agency/setup';
    }

    public function isComplete(Model $subject): bool
    {
        if (! $subject instanceof Agency) {
            return false;
        }

        return $subject->email !== null && $subject->phone !== null && $subject->legal_name !== null;
    }
}
