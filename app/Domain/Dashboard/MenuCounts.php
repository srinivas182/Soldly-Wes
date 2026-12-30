<?php

namespace App\Domain\Dashboard;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Booking\Booking;
use App\Domain\Developer\Models\DeveloperApp;
use App\Domain\Hq\WorkQueue;
use App\Domain\Inbox\InboxAccess;
use App\Domain\Inspection\InspectionAccess;
use App\Domain\Leads\Models\AppraisalMatchAgent;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Review\ListingReview;
use App\Domain\Marketing\Models\MarketingTemplate;
use App\Domain\Offer\Models\Offer;
use App\Domain\Seller\HqPrivateSelling;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The numbers on the back-office menu (Sprint 53.4, owner test 1f): what is waiting for this person, on the item
 * that opens it. Leads, the inbox, approvals, offers and appraisal requests count until they are handled; new
 * bookings and appraisals booked count until the page that lists them is opened.
 */
class MenuCounts
{
    /** The pages whose count clears when they are opened. */
    public const SEEN_PAGES = ['bookings' => 'bookings', 'pipeline' => 'pipeline'];

    /** How far back "new" goes for someone who has never opened the page. */
    private const FIRST_LOOK_DAYS = 7;

    public function __construct(
        private readonly CurrentAgency $current,
        private readonly InboxAccess $inbox,
        private readonly InspectionAccess $listings,
    ) {}

    /** @return array<string, int> only the counts above zero */
    public function for(User $user, string $area): array
    {
        if ($area === 'admin') {
            return $user->isPlatformStaff() ? $this->hq() : [];
        }
        if ($area === 'seller') {
            // A private seller sees at a glance that buyers wrote (retest 30 Dec 2026, Sprint 70.10).
            $counts = [
                'inbox' => $this->inbox->query($user, 'seller')->where('status', 'open')->whereNotNull('waiting_since')->count(),
                'offers' => Offer::query()->visible()->whereIn('status', Offer::OPEN)->where('awaiting', 'seller')
                    ->whereIn('listing_id', DB::table('listings')->whereNull('agency_id')->where('seller_id', $user->id)->select('id'))->count(),
            ];

            return array_filter($counts, fn (int $n) => $n > 0);
        }
        $agencyId = $this->current->id();
        if ($agencyId === null || ! in_array($area, ['agency', 'agent'], true)) {
            return [];
        }
        $lead = $area === 'agency' && in_array($this->current->role(), [AgencyRole::Principal, AgencyRole::Admin], true);
        $own = ! $lead; // agents, and assistants in the agency area, see their own

        $waiting = $this->inbox->query($user, $area)->where('status', 'open')->whereNotNull('waiting_since')->count();
        $prospects = PipelineDeal::query()->where('agency_id', $agencyId)->where('stage', 'new')->whereNull('first_contacted_at')
            ->where('created_at', '>=', now()->subDays(60))->when($own, fn (Builder $q) => $q->where('agent_id', $user->id))->count();

        $counts = [
            'leads' => $prospects + $waiting, // the same queue as New leads (Sprint 50.4)
            'inbox' => $waiting,
            'offers' => Offer::query()->visible()->whereIn('status', Offer::OPEN)->where('awaiting', 'seller')
                ->whereIn('listing_id', $this->listings->listings($user, $area, 'offers')->select('listings.id'))->count(),
            'pipeline' => Booking::query()->where('agency_id', $agencyId)->where('kind', 'appraisal')->where('status', 'booked')
                ->when($own, fn (Builder $q) => $q->where('user_id', $user->id))
                ->where('created_at', '>', $this->seenAt($user, $agencyId, 'pipeline'))->count(),
        ];
        if ($lead) {
            $counts['approvals'] = ListingReview::query()->where('agency_id', $agencyId)->pending()->count();
        }
        if ($area === 'agent') {
            $counts['bookings'] = Booking::query()->where('agency_id', $agencyId)->where('user_id', $user->id)->where('status', 'booked')
                ->where('starts_at', '>=', now())->where('created_at', '>', $this->seenAt($user, $agencyId, 'bookings'))->count();
            $counts['appraisals'] = AppraisalMatchAgent::query()->where('user_id', $user->id)->where('status', 'offered')
                ->whereHas('appraisalMatch', fn (Builder $q) => $q->where('status', 'open'))->count();
        }

        return array_filter($counts, fn (int $n) => $n > 0);
    }

    /**
     * HQ's menu (Sprint 59.1): what is waiting on each page, the same numbers as the work queue.
     *
     * @return array<string, int>
     */
    private function hq(): array
    {
        $queue = app(WorkQueue::class)->counts();
        $counts = [
            'queue' => $queue['total'],
            'licences' => Agency::query()->where('is_sandbox', false)->whereNull('licence_verified_at')->count(),
            'enquiries' => $queue['enquiries'],
            'websiteRequests' => $queue['website'],
            'payments' => $queue['payments'],
            'trust' => $queue['trust'],
            'apps' => DeveloperApp::query()->where('review_status', 'pending')->count(),
            'templates' => MarketingTemplate::query()->where('owner', 'designer')->where('status', 'in_review')->count(),
        ] + app(HqPrivateSelling::class)->menuCounts(); // Sprint 69.5: the Private selling menu

        return array_filter($counts, fn (int $n) => $n > 0);
    }

    /** Opening a page clears its count: called for each page view in the agency and agent areas. */
    public function opened(User $user, string $path): void
    {
        $agencyId = $this->current->id();
        $segments = explode('/', trim($path, '/'));
        $key = self::SEEN_PAGES[$segments[1] ?? ''] ?? null;
        if ($agencyId === null || $key === null || ! in_array($segments[0], ['agency', 'agent'], true)) {
            return;
        }
        DB::table('menu_seen')->upsert([['user_id' => $user->id, 'agency_id' => $agencyId, 'key' => $key, 'seen_at' => now()]], ['user_id', 'agency_id', 'key'], ['seen_at']);
    }

    private function seenAt(User $user, int $agencyId, string $key): Carbon
    {
        $seen = DB::table('menu_seen')->where('user_id', $user->id)->where('agency_id', $agencyId)->where('key', $key)->value('seen_at');

        return is_string($seen) ? Carbon::parse($seen) : now()->subDays(self::FIRST_LOOK_DAYS);
    }
}
