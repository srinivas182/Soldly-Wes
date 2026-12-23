<?php

namespace App\Domain\Hq;

use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Move\Assist\SupportGrant;
use App\Domain\Ai\Credits\AiCredits;
use App\Domain\Listing\Enums\ListingStatus;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What HQ knows about an agency (Sprint 59.4): its health score and the facts behind the agency panel.
 *
 * Health, out of 100, is four equal parts, each worth 25:
 * - someone signed in during the last 7 days;
 * - at least one listing is live (for sale or under offer);
 * - no buyer has waited more than a day for a reply;
 * - the plan is paid up (active, or on a trial).
 * Under 50 means someone at HQ should call them.
 */
class AgencyInsights
{
    public const CALL_BELOW = 50;

    /**
     * Health for many agencies at once, with a few queries.
     *
     * @param  Collection<int, Agency>  $agencies  with their subscription loaded
     * @return array<int, array{score: int, parts: array{signed_in: bool, listings_live: bool, replies_on_time: bool, paid_up: bool}, agents: int, people: int, listings: int, last_active: string|null}>
     */
    public function health(Collection $agencies): array
    {
        $ids = $agencies->pluck('id')->all();
        if ($ids === []) {
            return [];
        }
        $lastLogin = DB::table('agency_user')->join('users', 'users.id', '=', 'agency_user.user_id')->whereIn('agency_user.agency_id', $ids)->where('agency_user.status', 'active')
            ->groupBy('agency_user.agency_id')->selectRaw('agency_user.agency_id, max(users.last_login_at) as at, count(*) as people, sum(case when agency_user.role = ? then 1 else 0 end) as agents', ['agent'])
            ->get()->keyBy('agency_id');
        $live = DB::table('listings')->whereIn('agency_id', $ids)->whereIn('status', [ListingStatus::Active->value, ListingStatus::UnderOffer->value])
            ->groupBy('agency_id')->selectRaw('agency_id, count(*) as n')->pluck('n', 'agency_id');
        $late = DB::table('conversations')->whereIn('agency_id', $ids)->where('status', 'open')->where('waiting_since', '<', now()->subDay())
            ->groupBy('agency_id')->selectRaw('agency_id, count(*) as n')->pluck('n', 'agency_id');

        $out = [];
        foreach ($agencies as $agency) {
            $login = $lastLogin->get($agency->id);
            $at = $login?->at;
            $status = $agency->subscription?->status;
            $parts = [
                'signed_in' => $at !== null && strtotime((string) $at) >= now()->subDays(7)->getTimestamp(),
                'listings_live' => (int) ($live[$agency->id] ?? 0) > 0,
                'replies_on_time' => (int) ($late[$agency->id] ?? 0) === 0,
                'paid_up' => in_array($status, [SubscriptionStatus::Active, SubscriptionStatus::Trialing], true),
            ];
            $out[$agency->id] = [
                'score' => 25 * count(array_filter($parts)),
                'parts' => $parts,
                'agents' => (int) ($login->agents ?? 0),
                'people' => (int) ($login->people ?? 0),
                'listings' => (int) ($live[$agency->id] ?? 0),
                'last_active' => $at === null ? null : date(DATE_ATOM, (int) strtotime((string) $at)),
            ];
        }

        return $out;
    }

    /**
     * Everything in the agency panel.
     *
     * @return array<string, mixed>
     */
    public function panel(Agency $agency): array
    {
        $agency->loadMissing(['subscription.plan', 'storefront']);
        $health = $this->health(collect([$agency]))[$agency->id];
        $sub = $agency->subscription;
        $principal = DB::table('agency_user')->join('users', 'users.id', '=', 'agency_user.user_id')->where('agency_user.agency_id', $agency->id)
            ->where('agency_user.role', 'principal')->where('agency_user.status', 'active')->orderBy('agency_user.id')->first(['users.name', 'users.email', 'users.phone']);
        $grant = SupportGrant::query()->where('agency_id', $agency->id)->where('status', 'active')->where('access_until', '>', now())->latest('id')->first();
        $credits = app(AiCredits::class)->summary($agency->id);

        return [
            'id' => $agency->id,
            'name' => $agency->name,
            'legal_name' => $agency->legal_name,
            'state' => $agency->licence_state,
            'since' => $agency->created_at?->toIso8601String(),
            'licence' => $agency->licence_number === null ? null : WorkQueue::licence($agency->licence_state, $agency->licence_number),
            'licence_verified' => $agency->licence_verified_at !== null,
            'abn' => $agency->abn,
            'plan' => $sub?->plan->name,
            'status' => $sub?->status->value,
            'status_label' => $sub?->status->label(),
            'monthly_cents' => $sub?->monthlyCents(),
            'next_invoice' => $sub === null ? null : ($sub->status === SubscriptionStatus::Trialing ? $sub->trial_ends_at : $sub->current_period_ends_at)?->toIso8601String(),
            'trial_days_left' => $sub?->trialDaysLeft(),
            'has_card' => $sub?->hasCard() ?? false,
            'health' => $health,
            'sold_this_month' => DB::table('listings')->where('agency_id', $agency->id)->where('sold_at', '>=', now('Australia/Sydney')->startOfMonth()->utc())->count(),
            'waiting_buyers' => DB::table('conversations')->where('agency_id', $agency->id)->where('status', 'open')->whereNotNull('waiting_since')->count(),
            'ai_credits' => ['left' => $credits['left'], 'included' => $credits['included']],
            'principal' => $principal === null ? null : ['name' => (string) $principal->name, 'email' => (string) $principal->email, 'phone' => $principal->phone === null ? null : (string) $principal->phone],
            'website' => $agency->storefront?->url(),
            'support_grant' => $grant === null ? null : ['id' => $grant->id, 'until' => $grant->access_until->toIso8601String()],
            'activity' => $this->activity($agency->id),
        ];
    }

    /**
     * The latest things that happened, with repeats of the same thing on the same day folded into one line.
     *
     * @return list<array{what: string, at: string, times: int}>
     */
    private function activity(int $agencyId): array
    {
        $out = [];
        foreach (DB::table('audit_logs')->where('agency_id', $agencyId)->latest('id')->limit(60)->get(['event', 'created_at']) as $r) {
            $at = date(DATE_ATOM, (int) strtotime((string) $r->created_at));
            $what = self::describe((string) $r->event);
            $last = count($out) - 1;
            if ($last >= 0 && $out[$last]['what'] === $what && substr($out[$last]['at'], 0, 10) === substr($at, 0, 10)) {
                $out[$last]['times']++;

                continue;
            }
            if (count($out) === 6) {
                break;
            }
            $out[] = ['what' => $what, 'at' => $at, 'times' => 1];
        }

        return $out;
    }

    /** "listings.published" reads as "Listings published". */
    public static function describe(string $event): string
    {
        return ucfirst(str_replace(['.', '_'], ' ', $event));
    }
}
