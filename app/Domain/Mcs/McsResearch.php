<?php

namespace App\Domain\Mcs;

use App\Domain\Ai\AiClient;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use App\Support\Brand;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Background research for tailored MCS cards (Sprint 35.4). Once a month, and when a milestone
 * happens, Claude reads business facts Soldly already holds about an agency and the person (counts
 * and places only, never contacts' details or deal figures), writes a short interest profile and
 * one card within a theme HQ has approved. Every card is checked before anyone sees it: nothing
 * SoldSolo sells, no amounts, no names. Themes in "review" wait for HQ to approve each card.
 */
class McsResearch
{
    public const FRESH_DAYS = 45;

    public function __construct(private readonly AiClient $ai, private readonly McsPartner $mcs, private readonly AuditLogger $audit) {}

    /**
     * Everyone who can see the card: agency principals, admins and agents, not turned off.
     *
     * @return Collection<int, User>
     */
    public function subjects(): Collection
    {
        return User::query()->whereNull('mcs_opted_out_at')->whereNull('platform_role')
            ->whereIn('id', DB::table('agency_user')->where('status', 'active')->whereIn('role', ['principal', 'admin', 'agent'])->select('user_id'))
            ->orderBy('id')->get();
    }

    /** Monthly: a fresh profile and card for everyone. */
    public function runMonthly(): int
    {
        $n = 0;
        foreach ($this->subjects() as $user) {
            $n += $this->generate($user) !== null ? 1 : 0;
        }

        return $n;
    }

    /** Weekly: a new card for anyone who just reached a milestone. */
    public function runMilestones(): int
    {
        $n = 0;
        foreach ($this->subjects() as $user) {
            $milestone = $this->milestone($user);
            $profile = DB::table('mcs_profiles')->where('user_id', $user->id)->first();
            if ($milestone !== null && ($profile === null || $profile->milestone !== $milestone)) {
                $n += $this->generate($user, $milestone) !== null ? 1 : 0;
            }
        }

        return $n;
    }

    /**
     * Business facts for one person: counts, places and what they use. No contacts, no amounts.
     *
     * @return array<string, mixed>
     */
    public function facts(User $user): array
    {
        $membership = DB::table('agency_user')->where('user_id', $user->id)->where('status', 'active')->orderBy('id')->first();
        if ($membership === null) {
            return [];
        }
        $agencyId = (int) $membership->agency_id;
        $listings = DB::table('listings')->where('agency_id', $agencyId);
        $mine = fn () => DB::table('listings')->where('agency_id', $agencyId)->where('lead_agent_id', $user->id);
        $count = fn (string $table, int $days, ?string $userColumn = null) => DB::table($table)->where('agency_id', $agencyId)
            ->when($userColumn, fn ($q, string $column) => $q->where($column, $user->id))->where('created_at', '>=', now()->subDays($days))->count();

        return [
            'role' => (string) $membership->role,
            'team_size' => DB::table('agency_user')->where('agency_id', $agencyId)->where('status', 'active')->count(),
            'joined_team_last_month' => DB::table('agency_user')->where('agency_id', $agencyId)->where('status', 'active')->where('created_at', '>=', now()->subDays(30))->count(),
            'offices' => DB::table('offices')->where('agency_id', $agencyId)->count(),
            'states' => (clone $listings)->distinct()->pluck('state')->filter()->values()->all(),
            'busiest_suburbs' => (clone $listings)->where('created_at', '>=', now()->subDays(90))->groupBy('suburb_name')->orderByRaw('count(*) desc')->limit(3)->pluck('suburb_name')->all(),
            'property_types' => (clone $listings)->groupBy('property_type')->orderByRaw('count(*) desc')->limit(3)->pluck('property_type')->all(),
            'new_listings_last_week' => (clone $listings)->where('created_at', '>=', now()->subDays(7))->count(),
            'new_listings_last_month' => (clone $listings)->where('created_at', '>=', now()->subDays(30))->count(),
            'their_listings_last_month' => $mine()->where('created_at', '>=', now()->subDays(30))->count(),
            'sales_last_month' => (clone $listings)->whereNotNull('sold_at')->where('sold_at', '>=', now()->subDays(30))->count(),
            'uses' => array_keys(array_filter([
                'newsletters' => $count('newsletters', 60) > 0,
                'campaigns' => $count('campaigns', 60) > 0,
                'paid ads' => $count('ad_campaigns', 60) > 0,
                'website builder' => DB::table('site_pages')->where('created_at', '>=', now()->subDays(90))->exists(),
            ])),
            'ideas_they_sent' => DB::table('ideas')->where('user_id', $user->id)->where('kind', 'idea')->latest('id')->limit(3)->pluck('title')->all(),
        ];
    }

    /** A milestone in the last 14 days: first sale through Soldly, 100th contact, a new office. */
    public function milestone(User $user): ?string
    {
        $membership = DB::table('agency_user')->where('user_id', $user->id)->where('status', 'active')->orderBy('id')->first();
        if ($membership === null) {
            return null;
        }
        $agencyId = (int) $membership->agency_id;
        $since = now()->subDays(14);
        $sales = DB::table('listings')->where('agency_id', $agencyId)->whereNotNull('sold_at');
        if ((clone $sales)->count() === 1 && (clone $sales)->where('sold_at', '>=', $since)->exists()) {
            return 'first_sale';
        }
        $contacts = DB::table('contacts')->where('agency_id', $agencyId)->whereNull('owner_user_id');
        $total = (clone $contacts)->count();
        if ($total >= 100 && $total - (clone $contacts)->where('created_at', '>=', $since)->count() < 100) {
            return 'contacts_100';
        }
        if (DB::table('offices')->where('agency_id', $agencyId)->count() > 1 && DB::table('offices')->where('agency_id', $agencyId)->where('created_at', '>=', $since)->exists()) {
            return 'new_office';
        }

        return null;
    }

    /** Research one person and write their card. Returns the profile row id, or null if it couldn't be done. */
    public function generate(User $user, ?string $milestone = null): ?int
    {
        $angles = DB::table('mcs_angles')->where('mode', '!=', 'paused')->orderBy('sort')->get(['key', 'name', 'description', 'mode']);
        if ($angles->isEmpty() || ! $this->ai->available() || $user->mcs_opted_out_at !== null) {
            return null;
        }
        $facts = $this->facts($user);
        if ($facts === []) {
            return null;
        }
        $milestone ??= $this->milestone($user);
        try {
            $answer = $this->ai->complete((string) config('ai.models.checker'),
                'You write one short, warm invitation from Mayura Consultancy Services (MCS), the technology company that built '.Brand::name().', to someone who uses '.Brand::name().'. '
                .'MCS helps with ideas OUTSIDE real estate. Never mention or offer anything about real estate, property, listings, CRMs, portals, agency websites or leads, '
                .'because '.Brand::name().' already provides those. Never include amounts, prices, percentages or anyone\'s name. Plain Australian English, no hype, no exclamation marks. '
                .'Use the facts only to choose a relevant theme and tone (for example a growing team, several regions, a milestone). '
                .'Answer with JSON only: {"profile": "two sentences about what this business is doing and might care about", "angle": "one theme key", '
                .'"headline": "at most 70 characters", "body": "at most 200 characters"}.',
                [['type' => 'text', 'text' => json_encode(['themes' => $angles->map(fn ($a) => ['key' => $a->key, 'about' => $a->description])->all(),
                    'facts' => $facts, 'milestone' => $milestone], JSON_UNESCAPED_UNICODE) ?: '']], 600)->json();
        } catch (\Throwable $e) {
            Log::info('MCS research unavailable: '.$e->getMessage());

            return null;
        }
        $angle = $angles->firstWhere('key', (string) ($answer['angle'] ?? ''));
        $headline = trim(mb_substr((string) ($answer['headline'] ?? ''), 0, 120));
        $body = trim(mb_substr((string) ($answer['body'] ?? ''), 0, 400));
        $profile = trim(mb_substr((string) ($answer['profile'] ?? ''), 0, 600));
        $reason = match (true) {
            $angle === null => 'No approved theme chosen',
            $headline === '' || $body === '' => 'Empty card',
            ($hits = $this->mcs->banned($headline.' '.$body)) !== [] => 'Mentions what '.Brand::name().' sells: '.implode(', ', $hits),
            preg_match('/[$%]|\d{3,}/', $headline.' '.$body) === 1 => 'Contains an amount or a number',
            mb_strlen($headline) > 80 || mb_strlen($body) > 240 => 'Too long',
            default => null,
        };
        $status = $reason !== null ? 'blocked' : ($angle->mode === 'auto' ? 'auto' : 'pending');
        DB::table('mcs_profiles')->updateOrInsert(['user_id' => $user->id], [
            'profile' => $profile, 'facts' => json_encode($facts), 'milestone' => $milestone, 'angle' => $angle?->key, 'headline' => $headline, 'body' => $body,
            'status' => $status, 'blocked_reason' => $reason, 'generated_at' => now(), 'reviewed_by' => null, 'reviewed_at' => null, 'updated_at' => now(), 'created_at' => now(),
        ]);
        if ($reason !== null) {
            $this->audit->log('mcs.card_blocked', $user, [], ['reason' => $reason], null);
        }

        return (int) DB::table('mcs_profiles')->where('user_id', $user->id)->value('id');
    }

    /** HQ approves, edits or blocks a card waiting for review. */
    public function review(int $profileId, string $decision, ?string $headline, ?string $body, User $by): void
    {
        $profile = DB::table('mcs_profiles')->where('id', $profileId)->first();
        abort_if($profile === null, 404);
        $headline = $headline !== null && $headline !== '' ? mb_substr($headline, 0, 120) : (string) $profile->headline;
        $body = $body !== null && $body !== '' ? mb_substr($body, 0, 400) : (string) $profile->body;
        if ($decision === 'approve' && $this->mcs->banned($headline.' '.$body) !== []) {
            throw ValidationException::withMessages(['body' => 'MCS cards can\'t offer what '.Brand::name().' sells.']);
        }
        DB::table('mcs_profiles')->where('id', $profileId)->update([
            'headline' => $headline, 'body' => $body, 'status' => $decision === 'approve' ? 'approved' : 'blocked',
            'blocked_reason' => $decision === 'approve' ? null : 'Blocked by HQ', 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'updated_at' => now(),
        ]);
        $this->audit->log('mcs.card_'.($decision === 'approve' ? 'approved' : 'blocked'), $by, [], ['profile' => $profileId], $by);
    }

    /**
     * This person's tailored card, if one is approved, fresh and its theme isn't paused.
     *
     * @return array{profile_id: int, angle: string, headline: string, body: string}|null
     */
    public function cardFor(User $user): ?array
    {
        $p = DB::table('mcs_profiles')->join('mcs_angles', 'mcs_angles.key', '=', 'mcs_profiles.angle')->where('mcs_profiles.user_id', $user->id)
            ->whereIn('mcs_profiles.status', ['approved', 'auto'])->where('mcs_angles.mode', '!=', 'paused')
            ->where('mcs_profiles.generated_at', '>=', now()->subDays(self::FRESH_DAYS))->first(['mcs_profiles.id', 'mcs_profiles.angle', 'mcs_profiles.headline', 'mcs_profiles.body']);

        return $p === null ? null : ['profile_id' => (int) $p->id, 'angle' => (string) $p->angle, 'headline' => (string) $p->headline, 'body' => (string) $p->body];
    }

    public static function isWeekend(?Carbon $at = null): bool
    {
        return ($at ?? now())->copy()->setTimezone('Australia/Sydney')->isWeekend();
    }
}
