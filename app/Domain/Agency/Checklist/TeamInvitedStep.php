<?php

namespace App\Domain\Agency\Checklist;

use App\Domain\Agency\Models\Agency;
use App\Domain\Shared\Checklist\ChecklistStep;
use Illuminate\Database\Eloquent\Model;

class TeamInvitedStep implements ChecklistStep
{
    public function key(): string
    {
        return 'team';
    }

    public function label(): string
    {
        return 'Invite your team';
    }

    public function description(): string
    {
        return 'Invite at least one agent so enquiries and jobs can be shared.';
    }

    public function actionUrl(): ?string
    {
        return '/agency/team';
    }

    public function isComplete(Model $subject): bool
    {
        if (! $subject instanceof Agency) {
            return false;
        }

        // A solo agent has no team to invite (Sprint 69.2), so the step is already done.
        return $subject->isSolo() || $subject->memberships()->count() > 1;
    }
}
