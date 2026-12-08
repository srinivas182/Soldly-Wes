<?php

namespace App\Domain\Identity\Checklist;

use App\Domain\Shared\Checklist\ChecklistStep;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class EmailVerifiedStep implements ChecklistStep
{
    public function key(): string
    {
        return 'email';
    }

    public function label(): string
    {
        return 'Verify your email';
    }

    public function description(): string
    {
        return 'So we can send you enquiries and offers.';
    }

    public function actionUrl(): ?string
    {
        return '/verify-email';
    }

    public function isComplete(Model $subject): bool
    {
        if (! $subject instanceof User) {
            return false;
        }

        return $subject->email_verified_at !== null;
    }
}
