<?php

namespace App\Domain\Agency\Checklist;

use App\Domain\Agency\Models\Agency;
use App\Domain\Shared\Checklist\ChecklistStep;
use Illuminate\Database\Eloquent\Model;

/** The agency's storefront has its logo, so sellers recognise the brand. */
class StorefrontBrandStep implements ChecklistStep
{
    public function key(): string
    {
        return 'brand';
    }

    public function label(): string
    {
        return 'Brand your storefront';
    }

    public function description(): string
    {
        return 'Add your logo and brand colour so sellers recognise you.';
    }

    public function actionUrl(): ?string
    {
        return '/agency/setup#brand';
    }

    public function isComplete(Model $subject): bool
    {
        return $subject instanceof Agency && $subject->storefront?->logo_path !== null;
    }
}
