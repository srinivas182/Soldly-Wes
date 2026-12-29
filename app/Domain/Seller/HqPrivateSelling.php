<?php

namespace App\Domain\Seller;

use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Enquiry\Enums\EnquiryStatus;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Leads\Models\AppraisalMatch;
use App\Domain\Leads\Models\AppraisalMatchAgent;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Enums\EnquiryStatus as QuestionStatus;
use App\Domain\Marketing\Enums\EnquiryType;
use App\Domain\Marketing\Models\PartnerEnquiry;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Models\ListingPortalState;
use Illuminate\Support\Carbon;

/**
 * HQ's private selling desk (Sprint 69.5, owner 29 Dec 2026): everything about the home owners Soldly sells to directly,
 * in one place. It reads what already exists (HQ's own listings, seller orders, "match me with agents" requests and
 * the enquiries inbox); nothing is copied. Buyer enquiries stay with the seller: HQ only sees the ones left unanswered.
 */
class HqPrivateSelling
{
    /** A buyer enquiry left this long without a reply shows on HQ's list, so HQ can nudge the seller. */
    public const UNANSWERED_HOURS = 24;

    /** @return array<string, mixed> */
    public function overview(?Carbon $now = null): array
    {
        $now ??= now();
        $listings = Listing::acrossAgencies()->whereNull('agency_id');
        $byStatus = (clone $listings)->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status')->map(fn ($c) => (int) $c);
        $hqListingIds = (clone $listings)->select('id');

        $paid = Order::query()->whereNull('agency_id')->whereIn('status', [OrderStatus::Paid, OrderStatus::PartlyRefunded])
            ->where('created_at', '>=', $now->copy()->startOfMonth());
        $unanswered = Enquiry::query()->whereIn('listing_id', $hqListingIds)->where('status', EnquiryStatus::New)
            ->whereNull('first_replied_at')->where('received_at', '<=', $now->copy()->subHours(self::UNANSWERED_HOURS));
        $nobodyYet = AppraisalMatch::query()->where('status', 'open')->where('accepted_count', 0)->where('due_at', '<=', $now);
        $questions = PartnerEnquiry::query()->where('type', EnquiryType::Seller)->where('status', QuestionStatus::New);

        $counts = [
            'live' => ($byStatus['active'] ?? 0) + ($byStatus['under_offer'] ?? 0),
            'awaiting' => $byStatus['pending_approval'] ?? 0,
            'drafts' => $byStatus['draft'] ?? 0,
            'sold' => $byStatus['sold'] ?? 0,
            'orders_month' => (clone $paid)->count(),
            'revenue_month_cents' => (int) (clone $paid)->sum('total_cents'),
            'assisted_open' => AppraisalMatch::query()->where('status', 'open')->where('accepted_count', 0)->count(),
            'nobody_yet' => (clone $nobodyYet)->count(),
            'questions' => (clone $questions)->count(),
            'unanswered' => (clone $unanswered)->count(),
            'credit_requests' => AppraisalMatchAgent::query()->where('credit_status', 'requested')->count(), // Sprint 70.1
            'call_seller' => (clone $unanswered)->where('received_at', '<=', $now->copy()->subHours(HqFollowUp::CALL_AFTER_HOURS))->count(),
        ];

        $needs = array_values(array_filter([
            $counts['awaiting'] > 0 ? ['label' => $this->plural($counts['awaiting'], 'listing waits', 'listings wait').' for HQ to check before going live', 'href' => '/admin/approvals', 'tone' => 'alert'] : null,
            $counts['nobody_yet'] > 0 ? ['label' => $this->plural($counts['nobody_yet'], 'assisted seller has', 'assisted sellers have').' no agency yet', 'href' => '/admin/private-selling/assisted?show=nobody', 'tone' => 'alert'] : null,
            $counts['credit_requests'] > 0 ? ['label' => $this->plural($counts['credit_requests'], 'agency asks', 'agencies ask').' for a lead fee back', 'href' => '/admin/private-selling/assisted#credits-title', 'tone' => 'alert'] : null,
            $counts['questions'] > 0 ? ['label' => $this->plural($counts['questions'], 'new question', 'new questions').' from home owners', 'href' => '/admin/enquiries?type=seller', 'tone' => 'normal'] : null,
            $counts['call_seller'] > 0 ? ['label' => $this->plural($counts['call_seller'], 'buyer has', 'buyers have').' waited over '.HqFollowUp::CALL_AFTER_HOURS.' hours: call the seller', 'href' => '/admin/private-selling/follow-up?show=call', 'tone' => 'alert'] : null,
            $counts['unanswered'] > $counts['call_seller'] ? ['label' => $this->plural($counts['unanswered'] - $counts['call_seller'], 'buyer enquiry', 'buyer enquiries').' unanswered for over '.self::UNANSWERED_HOURS.' hours', 'href' => '/admin/private-selling/follow-up', 'tone' => 'normal'] : null,
        ]));

        return [
            'counts' => $counts,
            'needs' => $needs,
            'stages' => [
                ['label' => 'Drafts', 'count' => $counts['drafts']],
                ['label' => 'Waiting for HQ', 'count' => $counts['awaiting']],
                ['label' => 'Live', 'count' => $counts['live']],
                ['label' => 'Sold', 'count' => $counts['sold']],
            ],
            'assisted' => AppraisalMatch::query()->with('suburb:id,name,state,postcode')->latest('id')->limit(6)->get()
                ->map(fn (AppraisalMatch $m) => [
                    'id' => $m->id,
                    'name' => $m->name,
                    'suburb' => "{$m->suburb->name} {$m->suburb->state}",
                    'type' => $m->property_type,
                    'timing' => $m->timing,
                    'status' => self::assistedStatus($m, $now),
                    'received' => $m->created_at?->toIso8601String(),
                ])->values()->all(),
            'questions' => (clone $questions)->latest()->limit(5)->get()
                ->map(fn (PartnerEnquiry $e) => ['id' => $e->id, 'name' => $e->name, 'message' => mb_strimwidth((string) $e->message, 0, 120, '…'), 'received' => $e->created_at->toIso8601String()])
                ->values()->all(),
        ];
    }

    /**
     * What waits on each page of the Private selling menu (the menu shows each count).
     *
     * @return array<string, int>
     */
    public function menuCounts(?Carbon $now = null): array
    {
        $now ??= now();
        $hqListingIds = Listing::acrossAgencies()->whereNull('agency_id')->select('id');

        return [
            'privateListings' => Listing::acrossAgencies()->whereNull('agency_id')->where('status', 'pending_approval')->count(),
            'privateAssisted' => AppraisalMatch::query()->where('status', 'open')->where('accepted_count', 0)->where('due_at', '<=', $now)->count()
                + AppraisalMatchAgent::query()->where('credit_status', 'requested')->count(), // Sprint 70.1: lead fee credits to decide
            'privateQuestions' => PartnerEnquiry::query()->where('type', EnquiryType::Seller)->where('status', QuestionStatus::New)->count(),
            'privateFollowUp' => Enquiry::query()->whereIn('listing_id', $hqListingIds)->where('status', EnquiryStatus::New)
                ->whereNull('first_replied_at')->where('received_at', '<=', $now->copy()->subHours(self::UNANSWERED_HOURS))->count(),
            // A private listing a portal turned down: HQ's accounts publish them, so HQ fixes them.
            'privatePortals' => ListingPortalState::query()->whereIn('listing_id', Listing::acrossAgencies()->whereNull('agency_id')->select('id'))
                ->where('status', PortalListingStatus::Rejected)->count(),
        ];
    }

    /** Where an assisted seller's request is, in HQ's words. */
    public static function assistedStatus(AppraisalMatch $m, Carbon $now): string
    {
        return match (true) {
            $m->status !== 'open' => $m->accepted_count > 0 ? 'Agency connected' : 'Closed',
            $m->accepted_count > 0 => 'Agency connected',
            $m->due_at <= $now => 'No agency yet',
            default => 'Waiting for an agency',
        };
    }

    private function plural(int $n, string $one, string $many): string
    {
        return $n.' '.($n === 1 ? $one : $many);
    }
}
