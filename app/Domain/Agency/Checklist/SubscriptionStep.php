<?php

namespace App\Domain\Agency\Checklist;

use App\Domain\Agency\Models\Agency;
use App\Domain\Shared\Checklist\ChecklistStep;
use Illuminate\Database\Eloquent\Model;

/** A card is on file, so the storefront keeps running after the free trial. */
class SubscriptionStep implements ChecklistStep
{
    public function key(): string
    {
        return 'subscription';
    }

    public function label(): string
    {
        return 'Add a card before your trial ends';
    }

    public function description(): string
    {
        return 'No charge until your free trial ends. Cancel any time.';
    }

    public function actionUrl(): ?string
    {
        return '/agency/billing';
    }

    public function isComplete(Model $subject): bool
    {
        if (! $subject instanceof Agency) {
            return false;
        }

        // Agencies set up by the SoldSolo team have no subscription to pay.
        return $subject->subscription === null || $subject->subscription->hasCard();
    }
}
