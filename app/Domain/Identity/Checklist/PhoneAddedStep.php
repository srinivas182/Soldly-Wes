<?php

namespace App\Domain\Identity\Checklist;

use App\Domain\Shared\Checklist\ChecklistStep;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class PhoneAddedStep implements ChecklistStep
{
    public function key(): string
    {
        return 'phone';
    }

    public function label(): string
    {
        return 'Add your phone number';
    }

    public function description(): string
    {
        return 'Buyers can reach you through a private number, so your own number stays hidden.';
    }

    public function actionUrl(): ?string
    {
        return '/settings/profile';
    }

    public function isComplete(Model $subject): bool
    {
        if (! $subject instanceof User) {
            return false;
        }

        return $subject->phone !== null && $subject->phone !== '';
    }
}
