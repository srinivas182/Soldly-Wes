<?php

namespace App\Domain\Dashboard;

use App\Domain\Authorities\Models\ListingAuthority;
use App\Domain\Compliance\ComplianceChecklist;
use App\Domain\Inbox\InboxAccess;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inspection\Feedback;
use App\Domain\Inspection\InspectionAccess;
use App\Domain\Inspection\InspectionTimes;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Inspection\Models\InspectionRequest;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Pipeline;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Review\ListingReview;
use App\Domain\Listing\Review\ReviewStatus;
use App\Domain\Offer\Models\ListingOfferSettings;
use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\Models\OfferRound;
use App\Domain\Offer\OfferPlans;
use App\Domain\Offer\OfferRoom;
use App\Domain\Sale\SaleReminders;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What needs doing today, most urgent first, for a seller, an agent or the whole agency, plus the
 * week's numbers. Every action links to the page where it gets done.
 *
 * @phpstan-type Action array{key: string, tone: string, title: string, detail: string|null, href: string|null, label: string|null}
 */
class ActionDashboard
{
    /** How long after an open home interested buyers should hear back. */
    private const FOLLOW_UP_DAYS = 3;

    public function __construct(
        private readonly InboxAccess $inbox,
        private readonly InspectionAccess $inspections,
        private readonly CurrentAgency $current,
    ) {}

    /**
     * @return list<Action>
     */
    public function actions(User $user, string $area): array
    {
        $listingIds = $this->listingIds($user, $area);
        $actions = [];

        // 1. Buyers waiting for a reply, longest first.
        $waiting = $this->waiting($user, $area, 50);
        if ($waiting !== []) {
            $first = $waiting[0];
            $count = count($waiting);
            $target = $this->target($area);
            $actions[] = [
                'key' => 'reply',
                'tone' => $first['minutes'] >= $target ? 'red' : 'orange',
                'title' => $count === 1 ? "Reply to {$first['name']}" : "Reply to {$count} buyers",
                'detail' => 'Waiting longest: '.$first['name'].', '.self::duration($first['minutes']).($first['listing'] !== null ? ' ('.$first['listing'].')' : ''),
                'href' => $count === 1 ? $first['href'] : "/{$area}/inbox?status=open",
                'label' => 'Reply',
            ];
        }

        // 2. Offers: to answer, expiring today, best-and-final deadlines, counters out, Victorian price updates.
        array_push($actions, ...$this->offerActions($area, $listingIds));

        // 2b. State compliance: live listings without the documents their state needs.
        array_push($actions, ...$this->complianceActions($area, $listingIds));
        array_push($actions, ...app(SaleReminders::class)->actions($area, $listingIds));

        // 3. Private inspection requests to confirm.
        $requests = InspectionRequest::query()->with(['contact', 'listing'])->whereIn('listing_id', $listingIds)->where('status', 'requested')->oldest('id')->get();
        if ($requests->isNotEmpty()) {
            $r = $requests->firstOrFail();
            $actions[] = [
                'key' => 'requests',
                'tone' => 'orange',
                'title' => $requests->count() === 1 ? '1 private inspection request' : $requests->count().' private inspection requests',
                'detail' => ($r->contact?->displayName() ?? 'A buyer').' would like: '.mb_strimwidth($r->preferred_times, 0, 80, '…'),
                'href' => "/{$area}/inspections",
                'label' => 'Offer a time',
            ];
        }

        // 4. Open homes in the next two days: check who is coming.
        $soon = Inspection::query()->with('listing')->whereIn('listing_id', $listingIds)->upcoming()->where('starts_at', '<', now()->addHours(48))->get();
        $booked = $soon->isEmpty() ? collect() : InspectionBooking::query()->whereIn('inspection_id', $soon->pluck('id'))->where('status', 'booked')
            ->selectRaw('inspection_id, sum(people) as people')->groupBy('inspection_id')->pluck('people', 'inspection_id');
        foreach ($soon as $inspection) {
            $people = (int) ($booked[$inspection->id] ?? 0);
            $actions[] = [
                'key' => 'inspection-'.$inspection->id,
                'tone' => 'blue',
                'title' => InspectionTimes::label($inspection).': '.($people === 0 ? 'no bookings yet' : ($people === 1 ? '1 person booked' : "{$people} people booked")),
                'detail' => $inspection->listing?->displayAddress(),
                'href' => "/{$area}/inspections/{$inspection->id}",
                'label' => "See who's coming",
            ];
        }

        // 5. Interested buyers from recent inspections who have not heard back from a person.
        $followUps = $this->followUps($listingIds);
        if ($followUps->isNotEmpty()) {
            $names = $followUps->map(fn (InspectionAttendance $a) => $a->share_with_seller || $area !== 'seller' ? ($a->contact?->displayName() ?? 'A buyer') : 'A buyer')->unique()->take(3)->implode(', ');
            $first = $followUps->firstOrFail();
            $actions[] = [
                'key' => 'follow-up',
                'tone' => 'green',
                'title' => $followUps->count() === 1 ? 'Follow up 1 interested buyer' : 'Follow up '.$followUps->count().' interested buyers',
                'detail' => $names.' (from recent inspections)',
                'href' => $first->inspection_id !== null ? "/{$area}/inspections/{$first->inspection_id}" : "/{$area}/inspections",
                'label' => 'Follow up',
            ];
        }

        // 6. Listings that need a fix: portal rejections and changes asked for in review.
        if ($area !== 'agent') {
            $rejected = ListingPortalState::query()->with(['portal', 'listing'])->whereIn('listing_id', $listingIds)->where('status', PortalListingStatus::Rejected->value)->limit(5)->get();
            foreach ($rejected as $state) {
                $actions[] = [
                    'key' => 'portal-'.$state->id,
                    'tone' => 'red',
                    'title' => 'Fix '.($state->listing?->displayAddress() ?? 'a listing').' for '.($state->portal->name ?? 'a portal'),
                    'detail' => $state->last_error !== null ? mb_strimwidth($state->last_error, 0, 120, '…') : 'The portal did not accept the listing.',
                    'href' => $state->listing !== null ? "/{$area}/listings/{$state->listing->public_id}/edit" : null,
                    'label' => 'Fix it',
                ];
            }
            $changes = ListingReview::query()->with('listing')->whereIn('listing_id', $listingIds)->where('status', ReviewStatus::ChangesRequested->value)->limit(5)->get();
            foreach ($changes as $review) {
                $actions[] = [
                    'key' => 'review-'.$review->id,
                    'tone' => 'orange',
                    'title' => 'Make the changes asked for on '.$review->listing->displayAddress(),
                    'detail' => $review->reason !== null ? mb_strimwidth($review->reason, 0, 120, '…') : null,
                    'href' => "/{$area}/listings/{$review->listing->public_id}/edit",
                    'label' => 'Make changes',
                ];
            }
        }
        // 7. Prospects in the pipeline: next steps due, no next step, proposals to send (Sprint 11.2).
        if (in_array($area, ['agent', 'agency'], true) && $this->current->id() !== null) {
            $deals = PipelineDeal::query()->where('agency_id', $this->current->id());
            if ($area === 'agent') {
                $deals->where('agent_id', $user->id);
            }
            array_push($actions, ...app(Pipeline::class)->actions($deals, $area));
            // Listing authorities ending within 14 days (Sprint 11.4).
            $ending = ListingAuthority::query()->with('deal')->where('agency_id', $this->current->id())->where('status', 'signed')
                ->whereDate('ends_on', '<=', now()->addDays(14)->toDateString())->whereDate('ends_on', '>=', now()->toDateString())
                ->when($area === 'agent', fn ($q) => $q->where('agent_id', $user->id))->orderBy('ends_on')->limit(5)->get();
            foreach ($ending as $a) {
                $actions[] = ['key' => 'authority-'.$a->id, 'tone' => 'orange', 'title' => 'Authority ends '.$a->ends_on->format('j M').': '.$a->deal->address,
                    'detail' => $a->state === 'QLD' ? 'Reappoint (Form 6, Part 10) before it expires.' : 'Talk to the owners about extending it.', 'href' => "/{$area}/authorities/{$a->id}", 'label' => 'Open'];
            }
        }
        if ($area === 'agency') {
            $pending = ListingReview::query()->where('agency_id', $this->current->id())->where('status', ReviewStatus::Pending->value)->count();
            if ($pending > 0) {
                $actions[] = [
                    'key' => 'approvals',
                    'tone' => 'orange',
                    'title' => $pending === 1 ? 'Approve 1 listing' : "Approve {$pending} listings",
                    'detail' => 'Agents are waiting for a principal to check their listings before they go live.',
                    'href' => '/agency/approvals',
                    'label' => 'Review',
                ];
            }
        }

        return $actions;
    }

    /**
     * @param  Collection<int, int>  $listingIds
     * @return list<Action>
     */
    private function complianceActions(string $area, Collection $listingIds): array
    {
        $actions = [];
        foreach (app(ComplianceChecklist::class)->overdue($listingIds) as $o) {
            $listing = $o['listing'];
            $actions[] = [
                'key' => 'compliance-'.$listing->id.'-'.$o['rule'],
                'tone' => 'red',
                'title' => $o['kind'] === 'late'
                    ? ($o['listing']->sale_method?->value === 'auction' ? "Make the {$o['label']} available: the auction is less than 14 days away" : "Make the {$o['label']} available: it is past 14 days since the first advert")
                    : "Advertised without the {$o['label']}",
                'detail' => $listing->displayAddress(),
                'href' => "/{$area}/listings/{$listing->public_id}/legal",
                'label' => 'Open the checklist',
            ];
        }

        return $actions;
    }

    /**
     * @param  Collection<int, int>  $listingIds
     * @return list<Action>
     */
    private function offerActions(string $area, Collection $listingIds): array
    {
        $actions = [];
        $listings = Listing::acrossAgencies()->with('package')->whereIn('id', $listingIds)->get()->keyBy('id');
        $room = fn (int $listingId) => ($l = $listings->get($listingId)) !== null && app(OfferPlans::class)->hasRoom($l) ? "/{$area}/offers/{$l->public_id}" : "/{$area}/offers";
        $open = Offer::query()->visible()->with(['contact', 'current'])->whereIn('listing_id', $listingIds)->whereIn('status', Offer::OPEN)->orderBy('id')->get()
            ->filter(fn (Offer $o) => ($l = $listings->get($o->listing_id)) !== null && OfferRoom::sealed($l) === null);

        $toAnswer = $open->filter(fn (Offer $o) => $o->status === 'submitted' && $o->awaiting === 'seller' && $o->deferred_at === null)->values();
        if ($toAnswer->isNotEmpty()) {
            $first = $toAnswer->first();
            $actions[] = [
                'key' => 'offers',
                'tone' => 'red',
                'title' => $toAnswer->count() === 1 ? 'Answer '.($first->contact?->displayName() ?? 'a buyer')."'s offer: ".$first->current?->priceText() : 'Answer '.$toAnswer->count().' offers',
                'detail' => $toAnswer->count() === 1 ? $listings->get($first->listing_id)?->displayAddress() : 'Highest: '.$toAnswer->sortByDesc(fn (Offer $o) => $o->current->price_cents ?? 0)->first()?->current?->priceText(),
                'href' => $room($first->listing_id),
                'label' => 'Open offers',
            ];
        }
        $endOfDay = now('Australia/Sydney')->endOfDay()->utc();
        $expiring = $open->filter(fn (Offer $o) => $o->open_until !== null && $o->open_until->lte($endOfDay))->values();
        if ($expiring->isNotEmpty()) {
            $actions[] = [
                'key' => 'offers-expiring',
                'tone' => 'orange',
                'title' => $expiring->count() === 1 ? '1 offer expires today' : $expiring->count().' offers expire today',
                'detail' => $expiring->map(fn (Offer $o) => ($o->contact?->displayName() ?? 'Buyer').' at '.$o->open_until?->copy()->setTimezone('Australia/Sydney')->format('g:ia'))->implode(', '),
                'href' => $room($expiring->first()->listing_id),
                'label' => 'Open offers',
            ];
        }
        foreach (OfferRound::query()->whereIn('listing_id', $listingIds)->whereNull('closed_at')->where('deadline', '<=', now()->addHours(48))->where('deadline', '>', now())->get() as $round) {
            $actions[] = [
                'key' => 'round-'.$round->id,
                'tone' => 'blue',
                'title' => 'Best and final closes '.$round->deadline->copy()->setTimezone('Australia/Sydney')->format('D j M, g:ia'),
                'detail' => $listings->get($round->listing_id)?->displayAddress(),
                'href' => $room($round->listing_id),
                'label' => 'See offers',
            ];
        }
        $countered = $open->filter(fn (Offer $o) => $o->status === 'countered')->values();
        if ($countered->isNotEmpty()) {
            $actions[] = [
                'key' => 'counters',
                'tone' => 'gray',
                'title' => $countered->count() === 1 ? '1 counter-offer waiting on the buyer' : $countered->count().' counter-offers waiting on buyers',
                'detail' => $countered->map(fn (Offer $o) => $o->contact?->displayName() ?? 'Buyer')->implode(', '),
                'href' => $room($countered->first()->listing_id),
                'label' => 'See offers',
            ];
        }
        foreach (ListingOfferSettings::query()->whereIn('listing_id', $listingIds)->whereNotNull('price_update_due_at')->get() as $settings) {
            $listing = $listings->get($settings->listing_id);
            if ($listing === null) {
                continue;
            }
            $actions[] = [
                'key' => 'price-'.$listing->id,
                'tone' => $listing->agency_id !== null ? 'red' : 'orange',
                'title' => 'Update the price of '.$listing->displayAddress().' to at least $'.number_format(intdiv((int) $settings->price_update_cents, 100)),
                'detail' => 'Victoria: a written offer above the advertised price was rejected. Due '.$settings->price_update_due_at?->copy()->setTimezone('Australia/Sydney')->format('D j M').'.',
                'href' => $room($listing->id),
                'label' => 'Update price',
            ];
        }

        return $actions;
    }

    /** Conversations marked "Needs a reply": the same number the Inbox shows (Sprint 23.1). */
    public function needsReply(User $user, string $area): int
    {
        return $this->inbox->query($user, $area)->where('status', 'open')->count();
    }

    /**
     * Buyers waiting for a reply, longest first.
     *
     * @return list<array{id: int, name: string, listing: string|null, minutes: int, assistant: bool, href: string}>
     */
    public function waiting(User $user, string $area, int $limit = 5): array
    {
        return array_values($this->inbox->query($user, $area)->with(['contact', 'listing'])->where('status', 'open')->whereNotNull('waiting_since')
            ->orderBy('waiting_since')->limit($limit)->get()
            ->map(fn (Conversation $c) => [
                'id' => $c->id,
                'name' => $c->contact?->displayName() ?? 'A buyer',
                'listing' => $c->listing?->displayAddress(),
                'minutes' => (int) floor(($c->waiting_since ?? now())->diffInMinutes(now())),
                'assistant' => $c->assistant_state === 'handed_over',
                'href' => "/{$area}/inbox/{$c->id}",
            ])->all());
    }

    /**
     * Today's inspections in each listing's own time zone, grouped by who is running them.
     *
     * @return list<array{host: string, inspections: list<array{id: int, when: string, address: string, booked: int, href: string}>}>
     */
    public function today(User $user, string $area): array
    {
        $listingIds = $this->listingIds($user, $area);
        // An agent's own listings, plus inspections they host elsewhere, such as a Get Help open home (Sprint 25.1).
        $candidates = Inspection::query()->with(['listing.leadAgent', 'host'])
            ->where(fn ($q) => $area === 'agent' ? $q->whereIn('listing_id', $listingIds)->orWhere('host_user_id', $user->id) : $q->whereIn('listing_id', $listingIds))
            ->whereNull('cancelled_at')
            ->whereBetween('starts_at', [now()->subDay(), now()->addDays(2)])->orderBy('starts_at')->get()
            ->filter(fn (Inspection $i) => InspectionTimes::local($i->starts_at, $i->listing)->isSameDay(InspectionTimes::local(now(), $i->listing)));
        $booked = $candidates->isEmpty() ? collect() : InspectionBooking::query()->whereIn('inspection_id', $candidates->pluck('id'))->where('status', 'booked')
            ->selectRaw('inspection_id, sum(people) as people')->groupBy('inspection_id')->pluck('people', 'inspection_id');

        return array_values($candidates
            ->groupBy(fn (Inspection $i) => $i->host->name ?? $i->listing?->leadAgent->name ?? 'No host yet')
            ->map(fn (Collection $items, string $host) => ['host' => $host, 'inspections' => array_values($items->map(fn (Inspection $i) => [
                'id' => $i->id,
                'when' => InspectionTimes::label($i),
                'address' => $i->listing?->displayAddress() ?? '',
                'booked' => (int) ($booked[$i->id] ?? 0),
                'href' => "/{$area}/inspections/{$i->id}",
            ])->all())])->all());
    }

    /**
     * This week (last seven days) against the week before.
     *
     * @param  Collection<int, int>|list<int>  $listingIds
     * @return array{views: int, views_before: int, portal_views: int, saves: int, enquiries: int, enquiries_before: int, attendees: int, feedback: int}
     */
    public function week(Collection|array $listingIds): array
    {
        $ids = collect($listingIds)->all();
        $now = now();
        $from = $now->copy()->subDays(7);
        $before = $now->copy()->subDays(14);
        $day = fn (Carbon $at) => $at->copy()->setTimezone('Australia/Sydney')->toDateString();

        $views = fn (Carbon $start, Carbon $end) => (int) DB::table('listing_views')->whereIn('listing_id', $ids)->where('date', '>', $day($start))->where('date', '<=', $day($end))->sum('views');
        $portal = DB::table('listing_portal_stats')->whereIn('listing_id', $ids)->where('date', '>', $day($from))->where('date', '<=', $day($now))
            ->selectRaw('coalesce(sum(views), 0) as views, coalesce(sum(saves), 0) as saves')->first();
        $enquiries = fn (Carbon $start, Carbon $end) => Conversation::query()->whereIn('listing_id', $ids)->whereBetween('created_at', [$start, $end])->count();

        return [
            'views' => $views($from, $now),
            'views_before' => $views($before, $from),
            'portal_views' => (int) ($portal->views ?? 0),
            'saves' => (int) ($portal->saves ?? 0),
            'enquiries' => $enquiries($from, $now),
            'enquiries_before' => $enquiries($before, $from),
            'attendees' => InspectionAttendance::query()->whereIn('listing_id', $ids)->whereBetween('checked_in_at', [$from, $now])->count(),
            'feedback' => InspectionAttendance::query()->whereIn('listing_id', $ids)->whereBetween('feedback_at', [$from, $now])->count(),
        ];
    }

    /**
     * The next inspection across these listings, with how many are booked.
     *
     * @param  Collection<int, int>|list<int>  $listingIds
     * @return array{id: int, when: string, address: string, booked: int, places_left: int|null, href: string}|null
     */
    public function next(Collection|array $listingIds, string $area): ?array
    {
        $inspection = Inspection::query()->with('listing')->whereIn('listing_id', collect($listingIds)->all())->upcoming()->first();
        if ($inspection === null) {
            return null;
        }

        return [
            'id' => $inspection->id,
            'when' => InspectionTimes::label($inspection),
            'address' => $inspection->listing?->displayAddress() ?? '',
            'booked' => (int) InspectionBooking::query()->where('inspection_id', $inspection->id)->where('status', 'booked')->sum('people'),
            'places_left' => $inspection->placesLeft(),
            'href' => "/{$area}/inspections/{$inspection->id}",
        ];
    }

    /**
     * What buyers said after inspecting: opinion counts and the latest comments.
     *
     * @param  Collection<int, int>|list<int>  $listingIds
     * @return array{count: int, opinions: list<array{label: string, count: int}>, comments: list<string>}
     */
    public function feedback(Collection|array $listingIds): array
    {
        $rows = InspectionAttendance::query()->whereIn('listing_id', collect($listingIds)->all())->whereNotNull('feedback_at')->latest('feedback_at')->limit(200)->get();
        $opinions = [];
        foreach (Feedback::OPINIONS as $key => $label) {
            $opinions[] = ['label' => $label, 'count' => $rows->filter(fn (InspectionAttendance $a) => ($a->feedback['opinion'] ?? null) === $key)->count()];
        }
        $comments = array_values($rows->map(fn (InspectionAttendance $a) => trim((string) ($a->feedback['comments'] ?? '')))->filter()->take(3)->all());

        return ['count' => $rows->count(), 'opinions' => $opinions, 'comments' => $comments];
    }

    /**
     * @return Collection<int, int>
     */
    public function listingIds(User $user, string $area): Collection
    {
        return $this->inspections->listings($user, $area)->pluck('id');
    }

    public static function duration(int $minutes): string
    {
        return match (true) {
            $minutes < 60 => $minutes.' min',
            $minutes < 1440 => intdiv($minutes, 60).' h',
            default => intdiv($minutes, 1440).' d',
        };
    }

    private function target(string $area): int
    {
        return $area === 'seller'
            ? (int) config('inbox.seller_response_target_minutes')
            : (int) ($this->current->get()->response_target_minutes ?? config('inbox.response_target_minutes'));
    }

    /**
     * Interested attendees from recent inspections with no reply from a person since they inspected.
     *
     * @param  Collection<int, int>  $listingIds
     * @return Collection<int, InspectionAttendance>
     */
    private function followUps(Collection $listingIds): Collection
    {
        return InspectionAttendance::query()->with('contact')->whereIn('listing_id', $listingIds)->where('checked_in_at', '>=', now()->subDays(self::FOLLOW_UP_DAYS))
            ->where('checked_in_at', '<=', now())->latest('checked_in_at')->get()
            ->filter(fn (InspectionAttendance $a) => in_array($a->interest, ['hot', 'warm'], true)
                || ($a->feedback['wants_contract'] ?? false) === true
                || in_array($a->feedback['opinion'] ?? null, ['love', 'like'], true))
            ->reject(fn (InspectionAttendance $a) => DB::table('messages')->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
                ->where('conversations.listing_id', $a->listing_id)->where('conversations.contact_id', $a->contact_id)
                ->where('messages.direction', 'out')->where('messages.sender_kind', 'user')->where('messages.created_at', '>=', $a->checked_in_at)->exists())
            ->values();
    }
}
