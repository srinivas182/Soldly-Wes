<?php

namespace App\Domain\Agency\Checklist;

use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Checklist\ChecklistStep;
use Illuminate\Database\Eloquent\Model;

class FirstListingStep implements ChecklistStep
{
    public function key(): string
    {
        return 'first_listing';
    }

    public function label(): string
    {
        return 'First listing';
    }

    public function description(): string
    {
        return 'Create your first listing or import your current ones.';
    }

    public function actionUrl(): ?string
    {
        return '/agency/listings/new'; // start one straight away (Sprint 48.25)
    }

    public function isComplete(Model $subject): bool
    {
        if (! $subject instanceof Agency) {
            return false;
        }

        return Listing::acrossAgencies()->where('agency_id', $subject->id)->exists();
    }
}
