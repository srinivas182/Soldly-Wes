<?php

namespace App\Domain\Agency\Checklist;

use App\Domain\Agency\Models\Agency;
use App\Domain\Shared\Checklist\ChecklistStep;
use App\Support\Brand;
use Illuminate\Database\Eloquent\Model;

/** The agency's own Stripe account is connected, so sellers can pay for packages. */
class PaymentsConnectedStep implements ChecklistStep
{
    public function key(): string
    {
        return 'payments';
    }

    public function label(): string
    {
        return 'Connect your Stripe account';
    }

    public function description(): string
    {
        return 'Sellers pay you directly for packages. '.Brand::name().' takes no fee per seller.';
    }

    public function actionUrl(): ?string
    {
        return '/agency/payments';
    }

    public function isComplete(Model $subject): bool
    {
        return $subject instanceof Agency && $subject->storefront?->paymentAccount?->canTakePayments() === true;
    }
}
