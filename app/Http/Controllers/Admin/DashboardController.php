<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Billing\BillingMetrics;
use App\Domain\Hq\CommandCentre;
use App\Domain\Hq\WorkQueue;
use App\Domain\Listing\Review\ListingReview;
use App\Domain\Marketing\Enums\EnquiryStatus;
use App\Domain\Marketing\Models\PartnerEnquiry;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HQ's command centre (Sprint 59.3): what is waiting, trends, trials ending, platform health and the funnel.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, BillingMetrics $metrics, WorkQueue $queue, CommandCentre $centre): Response
    {
        $items = $queue->items();

        return Inertia::render('admin/dashboard', [
            // Sprint 59.3: the command centre.
            'name' => Str::before((string) $request->user()?->name, ' '),
            'queue' => [
                'total' => count($items),
                'overdue' => count(array_filter($items, fn (array $i) => $i['state'] === 'overdue')),
                'groups' => WorkQueue::GROUPS,
                'top' => array_slice($items, 0, 6),
            ],
            'centre' => $centre->summary(),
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
