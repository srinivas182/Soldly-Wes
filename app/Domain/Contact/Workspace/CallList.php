<?php

namespace App\Domain\Contact\Workspace;

use App\Domain\Agency\Models\Agency;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Phone;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Newsletter\Engagement;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * "Who to call today" (Sprint 33.1): a short list, ranked, with the reason for each person.
 *
 * The signals come from what Soldly already holds: unanswered enquiries, open homes not followed
 * up, email clicks, people looking at several homes, appraisals that haven't become listings, a
 * home sold near someone, purchase anniversaries and calls the agent planned. People the agent
 * has already been in touch with in the last three days drop off, as do people who opted out of
 * marketing (unless they wrote first).
 */
class CallList
{
    public const SIZE = 15;

    /** Days a touch keeps someone off the list. */
    public const QUIET_DAYS = 3;

    public function __construct(private readonly ContactAccess $access) {}

    /**
     * Calls planned for the next week, after today (Sprint 54.1, QA 22 Dec 2026): a call-back set for Friday shows
     * here from the day it is planned, then moves into the list above on the day.
     *
     * @return list<array{contact_id: int, name: string, when: string, what: string}>
     */
    public function upcoming(User $user, Agency $agency, int $days = 7): array
    {
        $from = now('Australia/Sydney')->endOfDay()->utc();
        $to = now('Australia/Sydney')->addDays($days)->endOfDay()->utc();
        $rows = [];
        foreach (DB::table('tasks')->where('agency_id', $agency->id)->where('user_id', $user->id)->whereNull('done_at')->where('about_type', 'contact')
            ->where('due_at', '>', $from)->where('due_at', '<=', $to)->get(['about_id', 'title', 'due_at']) as $t) {
            $rows[] = ['contact_id' => (int) $t->about_id, 'at' => (string) $t->due_at, 'what' => (string) $t->title];
        }
        foreach (DB::table('pipeline_deals')->where('agency_id', $agency->id)->where('agent_id', $user->id)->whereNotNull('contact_id')->whereNotIn('stage', ['lost', 'settled'])
            ->whereNotNull('next_action')->where('next_action_at', '>', $from)->where('next_action_at', '<=', $to)->get(['contact_id', 'next_action', 'next_action_at']) as $d) {
            $rows[] = ['contact_id' => (int) $d->contact_id, 'at' => (string) $d->next_action_at, 'what' => (string) $d->next_action];
        }
        if ($rows === []) {
            return [];
        }
        $names = $this->access->visible($user, $agency)->whereIn('id', array_column($rows, 'contact_id'))->get()->keyBy('id');
        usort($rows, fn ($a, $b) => strcmp($a['at'], $b['at']));

        return array_values(array_filter(array_map(function (array $r) use ($names): ?array {
            $c = $names->get($r['contact_id']);

            return $c === null ? null : ['contact_id' => $c->id, 'name' => $c->displayName(),
                'when' => Carbon::parse($r['at'])->setTimezone('Australia/Sydney')->format('l j M'), 'what' => $r['what']];
        }, $rows)));
    }

    /**
     * @return list<array{contact: array{id: int, name: string, mobile: string|null, mobile_e164: string|null, email: string|null}, score: int, reasons: list<string>}>
     */
    public function for(User $user, Agency $agency, int $size = self::SIZE): array
    {
        $now = now();
        $found = []; // contact id => [score, reasons, own enquiry]
        $hit = function (int $contactId, int $score, string $reason, bool $theyAsked = false) use (&$found): void {
            $found[$contactId] ??= ['score' => 0, 'reasons' => [], 'asked' => false];
            $found[$contactId]['score'] = max($found[$contactId]['score'], $score) + (count($found[$contactId]['reasons']) > 0 ? 5 : 0);
            $found[$contactId]['reasons'][] = $reason;
            $found[$contactId]['asked'] = $found[$contactId]['asked'] || $theyAsked;
        };
        $myListings = DB::table('listings')->where('agency_id', $agency->id)->where('lead_agent_id', $user->id)->whereNull('deleted_at')->pluck('id');

        // 1. Calls the agent planned for today.
        foreach (DB::table('tasks')->where('agency_id', $agency->id)->where('user_id', $user->id)->whereNull('done_at')->where('about_type', 'contact')
            ->where('due_at', '<=', now('Australia/Sydney')->endOfDay()->utc())->get(['about_id', 'title']) as $t) {
            $hit((int) $t->about_id, 95, 'You planned this: '.$t->title);
        }

        // 2. Enquiries not answered yet (theirs to answer, or about their listings).
        $open = DB::table('conversations')->where('agency_id', $agency->id)->whereIn('status', ['open'])->whereNull('first_replied_at')
            ->where('created_at', '>=', $now->copy()->subDays(7))
            ->where(fn ($q) => $q->where('assigned_to', $user->id)->orWhere(fn ($q) => $q->whereNull('assigned_to')->whereIn('listing_id', $myListings)))->get(['contact_id', 'created_at']);
        foreach ($open as $c) {
            $hit((int) $c->contact_id, 100, 'Enquired '.Carbon::parse($c->created_at)->diffForHumans().' and hasn’t had a reply', true);
        }

        // 3. Came to an open home and hasn't been followed up.
        foreach (DB::table('inspection_attendances')->whereIn('listing_id', $myListings)->whereNull('followed_up_at')->where('checked_in_at', '>=', $now->copy()->subDays(7))
            ->join('listings', 'listings.id', '=', 'inspection_attendances.listing_id')->get(['contact_id', 'street_number', 'street_name']) as $a) {
            $hit((int) $a->contact_id, 85, 'Came to the open home at '.trim($a->street_number.' '.$a->street_name).', not followed up', true);
        }

        // 4. Clicked one of their emails in the last three days.
        $clicks = DB::table('campaign_recipients')->join('campaign_items', 'campaign_items.id', '=', 'campaign_recipients.campaign_item_id')
            ->join('campaigns', 'campaigns.id', '=', 'campaign_items.campaign_id')->whereIn('campaigns.listing_id', $myListings)
            ->where('campaign_recipients.clicked_at', '>=', $now->copy()->subDays(3))->get(['campaign_recipients.contact_id', 'campaigns.moment']);
        foreach ($clicks as $c) {
            $hit((int) $c->contact_id, 75, 'Clicked your '.str_replace('_', ' ', (string) $c->moment).' email');
        }

        // 4a. A seller prospect's next step is due or overdue (Sprint 50.6).
        foreach (DB::table('pipeline_deals')->where('agency_id', $agency->id)->where('agent_id', $user->id)->whereNotNull('contact_id')
            ->whereNotIn('stage', ['lost', 'settled'])->whereNotNull('next_action')->where('next_action_at', '<=', now('Australia/Sydney')->endOfDay()->utc())
            ->get(['contact_id', 'next_action', 'next_action_at']) as $d) {
            $late = Carbon::parse($d->next_action_at)->isPast();
            $hit((int) $d->contact_id, $late ? 92 : 88, ($late ? 'Overdue: ' : 'Due today: ').$d->next_action);
        }

        // 4b. Showing interest: a high engagement score from emails, links and homes viewed (Sprint 33.5).
        foreach ($this->access->visible($user, $agency)->where('engagement_score', '>=', Engagement::HOT)->where('engaged_at', '>=', $now->copy()->subDays(3))
            ->orderByDesc('engagement_score')->limit(20)->get() as $c) {
            $reasons = app(Engagement::class)->reasons($c);
            $hit($c->id, 80, 'Showing interest: '.($reasons !== [] ? implode(', ', $reasons) : 'active lately'));
        }

        // 5. Looking at several homes this month (bookings, open homes, enquiries across the agency).
        $since = $now->copy()->subDays(30);
        $busy = DB::query()->fromSub(
            DB::table('inspection_attendances')->join('listings', 'listings.id', '=', 'inspection_attendances.listing_id')->where('listings.agency_id', $agency->id)
                ->where('checked_in_at', '>=', $since)->select('inspection_attendances.contact_id', 'inspection_attendances.listing_id')
                ->union(DB::table('conversations')->where('agency_id', $agency->id)->whereNotNull('listing_id')->where('created_at', '>=', $since)->select('contact_id', 'listing_id'))
                ->union(DB::table('contact_activities')->where('agency_id', $agency->id)->whereIn('kind', ['open_home', 'enquiry'])->whereNotNull('listing_id') // history from the old system (Sprint 34.3)
                    ->where('happened_at', '>=', $since)->select('contact_id', 'listing_id')),
            'seen')->selectRaw('contact_id, count(distinct listing_id) as homes')->groupBy('contact_id')->havingRaw('count(distinct listing_id) >= 3')->get();
        foreach ($busy as $b) {
            $hit((int) $b->contact_id, 70, "Looked at {$b->homes} homes this month", true);
        }

        // 6. Appraised more than 90 days ago, not listed.
        foreach (DB::table('pipeline_deals')->where('agency_id', $agency->id)->where('agent_id', $user->id)->where('stage', 'appraised')->whereNull('listing_id')->whereNotNull('contact_id')
            ->where('stage_changed_at', '<=', $now->copy()->subDays(90))->get(['contact_id', 'address', 'stage_changed_at']) as $d) {
            $days = (int) Carbon::parse($d->stage_changed_at)->diffInDays($now);
            $hit((int) $d->contact_id, 60, "Appraised {$d->address} {$days} days ago, not listed yet");
        }

        // 7. A home sold near a vendor in the last two weeks (their address names the suburb).
        $sold = DB::table('listings')->where('agency_id', $agency->id)->where('status', ListingStatus::Sold->value)->whereNull('deleted_at')
            ->where('sold_at', '>=', $now->copy()->subDays(14))->get(['suburb_name', 'street_name', 'sold_at'])->groupBy(fn ($l) => mb_strtolower((string) $l->suburb_name));
        if ($sold->isNotEmpty()) {
            $vendors = $this->access->visible($user, $agency)->where('kind', 'vendor')->whereNotNull('address')->limit(2000)->get(['id', 'address']);
            foreach ($vendors as $v) {
                foreach ($sold as $suburb => $homes) {
                    $first = $homes->first();
                    if ($suburb !== '' && $first !== null && str_contains(mb_strtolower((string) $v->address), $suburb)) {
                        $hit($v->id, 50, 'A home in '.ucwords($suburb).' sold '.Carbon::parse($first->sold_at)->diffForHumans());
                        break;
                    }
                }
            }
        }

        // 8. Bought through the agency: anniversary this week.
        $week = collect(range(0, 6))->map(fn (int $d) => now('Australia/Sydney')->addDays($d)->format('m-d'))->all();
        foreach (DB::table('sales')->join('listings', 'listings.id', '=', 'sales.listing_id')->where('listings.agency_id', $agency->id)->whereNotNull('sales.settled_at')
            ->whereNotNull('sales.buyer_contact_id')->where('sales.settled_at', '<=', $now->copy()->subYear()->addDays(7))->get(['sales.buyer_contact_id', 'sales.settled_at']) as $s) {
            $settled = Carbon::parse($s->settled_at)->setTimezone('Australia/Sydney');
            if (in_array($settled->format('m-d'), $week, true)) {
                $years = (int) $settled->diffInYears(now('Australia/Sydney')->addDays(7));
                $hit((int) $s->buyer_contact_id, 40, "Bought {$years} ".($years === 1 ? 'year' : 'years').' ago this week');
            }
        }

        if ($found === []) {
            return [];
        }
        $contacts = $this->access->visible($user, $agency)->whereIn('id', array_keys($found))->get()->keyBy('id');
        $recent = DB::table('contact_activities')->whereIn('contact_id', $contacts->keys())->where('happened_at', '>=', $now->copy()->subDays(self::QUIET_DAYS))->pluck('contact_id')
            ->merge(DB::table('messages')->join('conversations', 'conversations.id', '=', 'messages.conversation_id')->whereIn('conversations.contact_id', $contacts->keys())
                ->where('messages.direction', 'out')->where('messages.created_at', '>=', $now->copy()->subDays(self::QUIET_DAYS))->pluck('conversations.contact_id'))
            ->flip();

        $list = [];
        foreach ($found as $id => $row) {
            /** @var Contact|null $contact */
            $contact = $contacts->get($id);
            if ($contact === null || isset($recent[$id]) || ($contact->opted_out_at !== null && ! $row['asked']) || ($contact->mobile === null && $contact->email === null)) {
                continue;
            }
            $list[] = [
                'contact' => ['id' => $contact->id, 'name' => $contact->displayName(), 'mobile' => Phone::display($contact->mobile), 'mobile_e164' => $contact->mobile, 'email' => $contact->email],
                'score' => min(100, $row['score']),
                'reasons' => array_values(array_unique($row['reasons'])),
            ];
        }
        usort($list, fn (array $a, array $b) => $b['score'] <=> $a['score'] ?: strcmp($a['contact']['name'], $b['contact']['name']));

        return array_slice($list, 0, $size);
    }
}
