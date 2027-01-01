<?php

namespace App\Domain\Identity;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\TemplateDesigner;
use App\Domain\Marketplace\Models\FullServiceMove;
use App\Domain\Partners\Models\Partner;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\Seller\Credits\PackageCredit;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Models\User;

/**
 * Works out which back-office areas a person can use, and where they should land after signing in.
 */
class AreaResolver
{
    public function __construct(private readonly CurrentAgency $currentAgency) {}

    /**
     * Areas in priority order. Everyone can use the buyer area.
     *
     * @return list<Area>
     */
    public function available(User $user): array
    {
        $areas = [];

        if ($user->isPlatformStaff()) {
            $areas[] = Area::Admin;
        }

        $role = $this->currentAgency->role();

        // Assistants work in the agency back office on the office's daily work (Sprint 48.12).
        if ($role !== null && ($role->canManageSettings() || $role === AgencyRole::Assistant)) {
            $areas[] = Area::Agency;
        }

        if ($role !== null && $role->canSell()) {
            $areas[] = Area::Agent;
        }

        if ($this->isSeller($user)) {
            $areas[] = Area::Seller;
        }

        $areas[] = Area::Buyer;

        // Template designers (Sprint 12.3), after the buyer area so it never becomes the home.
        if (TemplateDesigner::query()->where('user_id', $user->id)->exists()) {
            $areas[] = Area::Designer;
        }

        // Outside referral partners (Sprint 40.4); agencies and agents use Refer and earn in their own area.
        if (Partner::query()->where('kind', 'partner')->where('user_id', $user->id)->exists()) {
            $areas[] = Area::Partner;
        }

        return $areas;
    }

    public function home(User $user): Area
    {
        return $this->available($user)[0];
    }

    public function canUse(User $user, Area $area): bool
    {
        return in_array($area, $this->available($user), true);
    }

    private function isSeller(User $user): bool
    {
        // A seller who moved their listing to an agency (Sprint 10.5) still sees where it went.
        // Someone who signed up to sell (Sprint 70.7) sees My sale before they have a listing.
        return $user->signed_up_as === 'seller'
            || Listing::acrossAgencies()->where('seller_id', $user->id)->exists()
            || FullServiceMove::query()->where('seller_id', $user->id)->where('status', 'moved')->exists()
            // A seller who bought a package for their property before listing it (Sprint 30.3).
            || PackageCredit::query()->where('buyer_id', $user->id)->whereNull('agency_id')->where('status', '!=', PackageCredit::PENDING)->exists()
            // An owner with a Property Card, or one an agent sent them after the appraisal (Sprint 72.8).
            || PropertyCard::query()->where('owner_id', $user->id)->exists()
            || ($user->email_verified_at !== null && PropertyCard::query()->whereNull('owner_id')->whereNotNull('sent_at')->where('invite_email', mb_strtolower((string) $user->email))->exists());
    }
}
