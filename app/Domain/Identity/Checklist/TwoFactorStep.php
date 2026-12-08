<?php

namespace App\Domain\Identity\Checklist;

use App\Domain\Shared\Checklist\ChecklistStep;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class TwoFactorStep implements ChecklistStep
{
    public function key(): string
    {
        return 'two_factor';
    }

    public function label(): string
    {
        return 'Turn on two-step login';
    }

    public function description(): string
    {
        return 'Recommended: protects your sale and your documents.';
    }

    public function actionUrl(): ?string
    {
        return '/settings/two-factor';
    }

    public function isComplete(Model $subject): bool
    {
        if (! $subject instanceof User) {
            return false;
        }

        return $subject->hasTwoFactorEnabled();
    }
}
