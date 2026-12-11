<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Billing\BillingMetrics;
use App\Domain\Listing\Review\ListingReview;
use App\Domain\Marketing\Enums\EnquiryStatus;
use App\Domain\Marketing\Models\PartnerEnquiry;
use App\Http\Controllers\Controller;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Super admin overview: revenue (MRR, trial conversion, churn) and what needs attention.
 */
class DashboardController extends Controller
{
    public function __invoke(BillingMetrics $metrics): Response
    {
        return Inertia::render('admin/dashboard', [
            'stats' => [
                'agencies' => Agency::query()->where('is_sandbox', false)->count(),
                'users' => User::query()->count(),
                'new_enquiries' => PartnerEnquiry::query()->where('status', EnquiryStatus::New)->count(),
                'licences_to_check' => Agency::query()->where('is_sandbox', false)->whereNull('licence_verified_at')->count(),
                'approvals_waiting' => ListingReview::query()->pending()->whereNull('agency_id')->count(),
                // Sprint 20.3: a count like the other lines.
                'payment_problems' => AgencySubscription::query()->whereIn('status', [SubscriptionStatus::PastDue->value, SubscriptionStatus::Paused->value])->count(),
            ],
            'billing' => $metrics->summary(),
        ]);
    }
}
