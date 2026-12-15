<?php

namespace App\Domain\Coach;

use App\Domain\Academy\Academy;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\AiException;
use App\Domain\Ai\WordingChecks;
use App\Domain\Coach\Models\CoachMessage;
use App\Domain\Coach\Models\CoachPref;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * The daily coach (Sprint 42.6): a personalised tip of the day (hybrid: the person's own day plus the curated
 * library) and, only on days with a real win, an evening cheer. On by default; HQ, the agency and each person
 * can switch it off.
 */
class Coach
{
    private const TIP_RULES = <<<'TXT'
You are the daily coach inside {brand}, software for Australian real estate agents. Write today's tip for one agent.

Rules: one or two sentences, at most 40 words, warm and practical, Australian English, speaking to them as "you".
Use one specific thing from THEIR DAY if it helps; otherwise build on TODAY'S THEME. No greetings, emojis, hashtags,
quotes, made-up numbers, names of buyers or vendors, or legal advice. Write only the tip.
TXT;

    private const CHEER_RULES = <<<'TXT'
You write a short evening message of recognition inside {brand}, software for Australian real estate agents.

Rules: one or two sentences, at most 35 words, genuine and specific to TODAY'S WINS, Australian English, "you".
No exaggeration, no emojis or hashtags, no names of buyers or vendors, nothing that isn't in the wins. Write only the message.
TXT;

    public function __construct(private readonly AiClient $ai, private readonly Settings $settings) {}

    public function hqOn(): bool
    {
        return (bool) $this->settings->get('coach.enabled', true);
    }

    /** On for this person in this agency: HQ's switch and the agency's switch. */
    public function on(?int $agencyId): bool
    {
        if (! $this->hqOn()) {
            return false;
        }

        return $agencyId === null || (bool) (Agency::query()->whereKey($agencyId)->value('coach_on') ?? true);
    }

    public function today(CoachPref $pref): string
    {
        return now($pref->timezone)->toDateString();
    }

    /** Today's tip, written once and kept. */
    public function tip(User $user, ?int $agencyId): CoachMessage
    {
        $pref = CoachPref::for($user->id);
        $day = $this->today($pref);
        $existing = CoachMessage::query()->where('user_id', $user->id)->whereDate('day', $day)->where('kind', 'tip')->first();
        if ($existing !== null) {
            return $existing;
        }
        $theme = CoachTips::for($user->id, $day);
        $text = null;
        if ($this->ai->available()) {
            $signals = $this->signals($user, $agencyId, $pref);
            $ask = "TODAY'S THEME: {$theme}\n\nTHEIR DAY:\n".($signals === [] ? '- nothing special recorded' : '- '.implode("\n- ", $signals));
            $text = $this->write(self::TIP_RULES, $ask, 60);
        }

        return $this->keep($user, $agencyId, $day, 'tip', $text ?? $theme, $text !== null ? 'ai' : 'library');
    }

    /** Tonight's cheer, only if today had a real win (null otherwise). */
    public function cheer(User $user, ?int $agencyId): ?CoachMessage
    {
        $pref = CoachPref::for($user->id);
        $day = $this->today($pref);
        $existing = CoachMessage::query()->where('user_id', $user->id)->whereDate('day', $day)->where('kind', 'cheer')->first();
        if ($existing !== null) {
            return $existing;
        }
        $wins = $this->wins($user, $agencyId, $pref);
        if ($wins === []) {
            return null;
        }
        $text = $this->ai->available() ? $this->write(self::CHEER_RULES, "TODAY'S WINS:\n- ".implode("\n- ", $wins), 50) : null;

        return $this->keep($user, $agencyId, $day, 'cheer', $text ?? 'Good work today: '.lcfirst(implode('; ', $wins)).'. Keep it going tomorrow.', $text !== null ? 'ai' : 'library');
    }

    /**
     * What today looks like for this person, in plain words (no personal details of buyers or vendors).
     *
     * @return list<string>
     */
    public function signals(User $user, ?int $agencyId, CoachPref $pref): array
    {
        [$start, $end] = $this->dayBounds($pref);
        $out = [];
        $this->safely($out, function () use ($user, $start, $end): ?string {
            $n = DB::table('inspections')->join('listings', 'listings.id', '=', 'inspections.listing_id')->whereNull('inspections.cancelled_at')
                ->whereBetween('inspections.starts_at', [$start, $end])->where(fn ($q) => $q->where('inspections.host_user_id', $user->id)->orWhere('listings.lead_agent_id', $user->id))->count();

            return $n > 0 ? "{$n} open home".($n === 1 ? '' : 's').' today' : null;
        });
        $this->safely($out, function () use ($user): ?string {
            $n = DB::table('enquiries')->where('assigned_to', $user->id)->whereNull('first_replied_at')->where('received_at', '>=', now()->subDays(7))->count();

            return $n > 0 ? "{$n} enquir".($n === 1 ? 'y' : 'ies').' not replied to yet' : null;
        });
        $this->safely($out, function () use ($user): ?string {
            $quiet = DB::table('listings')->where('lead_agent_id', $user->id)->where('status', 'active')->where('listed_at', '<=', now()->subDays(14))
                ->whereNotExists(fn ($q) => $q->from('enquiries')->whereColumn('enquiries.listing_id', 'listings.id')->where('enquiries.received_at', '>=', now()->subDays(7)))
                ->count();

            return $quiet > 0 ? "{$quiet} listing".($quiet === 1 ? ' has' : 's have').' had no enquiries in a week' : null;
        });
        $this->safely($out, function () use ($user, $agencyId): ?string {
            $academy = app(Academy::class);
            if (! $academy->enabled()) {
                return null;
            }
            $home = $academy->home($user, $agencyId, $academy->catalogue($user, $agencyId));
            $parts = [];
            if (is_array($home['continue'] ?? null)) {
                $parts[] = 'next Academy lesson: "'.$home['continue']['lesson'].'" ('.$home['continue']['minutes'].' min)';
            }
            if (($home['streak'] ?? 0) > 1) {
                $parts[] = 'a '.$home['streak'].'-day learning streak';
            }

            return $parts === [] ? null : implode('; ', $parts);
        });

        return $out;
    }

    /**
     * Real wins today. Nothing is invented: an empty list means no cheer tonight.
     *
     * @return list<string>
     */
    public function wins(User $user, ?int $agencyId, CoachPref $pref): array
    {
        [$start, $end] = $this->dayBounds($pref);
        $out = [];
        $this->safely($out, function () use ($user, $start, $end): ?string {
            $n = DB::table('listings')->where('lead_agent_id', $user->id)->whereBetween('listed_at', [$start, $end])->count();

            return $n > 0 ? ($n === 1 ? 'a new listing went live' : "{$n} new listings went live") : null;
        });
        $this->safely($out, function () use ($user, $start, $end): ?string {
            $n = DB::table('offers')->join('listings', 'listings.id', '=', 'offers.listing_id')->where('listings.lead_agent_id', $user->id)
                ->where('offers.status', 'accepted')->whereBetween('offers.decided_at', [$start, $end])->count();

            return $n > 0 ? ($n === 1 ? 'an offer was accepted' : "{$n} offers were accepted") : null;
        });
        $this->safely($out, function () use ($user, $start, $end): ?string {
            $n = DB::table('listings')->where('lead_agent_id', $user->id)->whereBetween('sold_at', [$start, $end])->count();

            return $n > 0 ? ($n === 1 ? 'a home sold' : "{$n} homes sold") : null;
        });
        $this->safely($out, function () use ($user, $start, $end): ?string {
            $n = DB::table('academy_progress')->where('user_id', $user->id)->whereBetween('completed_at', [$start, $end])->count();

            return $n > 0 ? ($n === 1 ? 'you finished an Academy lesson' : "you finished {$n} Academy lessons") : null;
        });
        $this->safely($out, function () use ($user, $start, $end): ?string {
            $today = DB::table('academy_sim_sessions')->where('user_id', $user->id)->where('status', 'finished')->whereBetween('finished_at', [$start, $end])->max('score');
            if ($today === null) {
                return null;
            }
            $before = DB::table('academy_sim_sessions')->where('user_id', $user->id)->where('status', 'finished')->where('finished_at', '<', $start)->max('score');

            return $before !== null && (int) $today > (int) $before ? "your best practice score yet ({$today}/100)" : 'you practised a real conversation with AI';
        });

        return $out;
    }

    /** @return array{0: Carbon, 1: Carbon} the person's day, in UTC */
    private function dayBounds(CoachPref $pref): array
    {
        $now = now($pref->timezone);

        return [$now->copy()->startOfDay()->utc(), $now->copy()->endOfDay()->utc()];
    }

    /**
     * @param  list<string>  $out
     * @param  callable(): (string|null)  $fn
     */
    private function safely(array &$out, callable $fn): void
    {
        try {
            $line = DB::transaction(fn () => $fn());
            if (is_string($line) && $line !== '') {
                $out[] = $line;
            }
        } catch (Throwable) {
            // a signal we can't read is simply left out
        }
    }

    private function write(string $rules, string $ask, int $words): ?string
    {
        try {
            $text = Str::squish($this->ai->complete((string) config('ai.models.checker'), Brand::text($rules), [['type' => 'text', 'text' => $ask]], 200)->text);
        } catch (AiException) {
            return null;
        }
        $text = trim($text, " \"'");
        if ($text === '' || WordingChecks::contactDetails($text) !== [] || str_word_count($text) > $words) {
            return null;
        }

        return $text;
    }

    private function keep(User $user, ?int $agencyId, string $day, string $kind, string $text, string $source): CoachMessage
    {
        return CoachMessage::query()->firstOrCreate(['user_id' => $user->id, 'day' => $day, 'kind' => $kind], ['agency_id' => $agencyId, 'text' => Str::limit($text, 400, ''), 'source' => $source]);
    }
}
