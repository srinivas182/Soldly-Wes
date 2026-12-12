<?php

namespace App\Domain\Identity\Checklist;

use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Checklist\ChecklistStep;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class SellerListingStep implements ChecklistStep
{
    public function key(): string
    {
        return 'listing';
    }

    public function label(): string
    {
        return 'Create your listing';
    }

    public function description(): string
    {
        return 'Start with a free price estimate, then build your listing.';
    }

    public function actionUrl(): ?string
    {
        return '/estimate'; // the estimate starts the listing (Sprint 26.1)
    }

    public function isComplete(Model $subject): bool
    {
        if (! $subject instanceof User) {
            return false;
        }

        return Listing::acrossAgencies()->where('seller_id', $subject->id)->exists();
    }
}
