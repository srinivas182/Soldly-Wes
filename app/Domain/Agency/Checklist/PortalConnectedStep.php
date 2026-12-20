<?php

namespace App\Domain\Agency\Checklist;

use App\Domain\Agency\Models\Agency;
use App\Domain\Shared\Checklist\ChecklistStep;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use Illuminate\Database\Eloquent\Model;

class PortalConnectedStep implements ChecklistStep
{
    public function key(): string
    {
        return 'portals';
    }

    public function label(): string
    {
        return 'Connect a portal';
    }

    public function description(): string
    {
        return 'Connect realestate.com.au or Domain so listings can be published.';
    }

    public function actionUrl(): ?string
    {
        return '/agency/portals'; // a link on every step (Sprint 48.22)
    }

    public function isComplete(Model $subject): bool
    {
        if (! $subject instanceof Agency) {
            return false;
        }

        return AgencyPortalAccount::acrossAgencies()->where('agency_id', $subject->id)->where('status', 'connected')->exists();
    }
}
