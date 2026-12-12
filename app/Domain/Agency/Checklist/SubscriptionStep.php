<?php

namespace App\Domain\Agency\Checklist;

use App\Domain\Agency\Models\Agency;
use App\Domain\Shared\Checklist\ConditionalStep;
use Illuminate\Database\Eloquent\Model;

/**
 * A card is on file, so the storefront keeps running after the free trial. Agencies set up by the
 * SoldSolo team have no subscription to pay, so the step is left out for them (Sprint 23.3, AO-08).
 */
class SubscriptionStep implements ConditionalStep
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

    public function appliesTo(Model $subject): bool
    {
        return $subject instanceof Agency && $subject->subscription !== null;
    }

    public function isComplete(Model $subject): bool
    {
        return $subject instanceof Agency && $subject->subscription !== null && $subject->subscription->hasCard();
    }
}
