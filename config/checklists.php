<?php

use App\Domain\Agency\Checklist\AgencyLicenceStep;
use App\Domain\Agency\Checklist\AgencyProfileStep;
use App\Domain\Agency\Checklist\FirstListingStep;
use App\Domain\Agency\Checklist\HeadOfficeStep;
use App\Domain\Agency\Checklist\PaymentsConnectedStep;
use App\Domain\Agency\Checklist\PortalConnectedStep;
use App\Domain\Agency\Checklist\StorefrontBrandStep;
use App\Domain\Agency\Checklist\SubscriptionStep;
use App\Domain\Agency\Checklist\TeamInvitedStep;
use App\Domain\Identity\Checklist\EmailVerifiedStep;
use App\Domain\Identity\Checklist\PhoneAddedStep;
use App\Domain\Identity\Checklist\SellerListingStep;
use App\Domain\Identity\Checklist\TwoFactorStep;

/*
| Setup checklists. Each step checks itself against live data. Later sprints add steps
| (email domain, payments, brand kit) by adding classes here.
*/
return [

    'agency_onboarding' => [
        AgencyProfileStep::class,
        AgencyLicenceStep::class,
        StorefrontBrandStep::class,
        PaymentsConnectedStep::class,
        HeadOfficeStep::class,
        TeamInvitedStep::class,
        PortalConnectedStep::class,
        FirstListingStep::class,
        SubscriptionStep::class,
    ],

    'seller_onboarding' => [
        EmailVerifiedStep::class,
        PhoneAddedStep::class,
        SellerListingStep::class,
        TwoFactorStep::class,
    ],

];
