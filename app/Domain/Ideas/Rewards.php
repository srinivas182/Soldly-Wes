<?php

namespace App\Domain\Ideas;

use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use App\Support\Brand;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Rewards for helping build Soldly (Sprint 35.2): AI credits when an idea ships or a problem is
 * confirmed (once each, capped each month), a public thank-you only with the person's yes, and a
 * founding contributor badge in the first year. Credits pay for AI use beyond the monthly
 * allowance and expire 12 months after they are given.
 */
class Rewards
{
    /** What HQ can set in Admin → Rewards, and the starting values. */
    public const RULES = [
        'idea_shipped' => 50,
        'problem_confirmed' => 10,
        'security_confirmed' => 100,
        'monthly_cap' => 300,
        'credit_months' => 12,
    ];

    public const FOUNDING_UNTIL = '2027-12-31';

    public function __construct(private readonly Settings $settings, private readonly AuditLogger $audit) {}

    /** @return array<string, int|string> */
    public function rules(): array
    {
        $rules = [];
        foreach (self::RULES as $key => $default) {
            $rules[$key] = max(0, (int) $this->settings->get('rewards.'.$key, $default));
        }
        $rules['founding_until'] = (string) $this->settings->get('rewards.founding_until', self::FOUNDING_UNTIL);

        return $rules;
    }

    /** @param  array<string, int|string>  $rules */
    public function saveRules(array $rules, User $by): void
    {
        foreach (array_keys(self::RULES) as $key) {
            if (isset($rules[$key])) {
                $this->settings->set('rewards.'.$key, max(0, (int) $rules[$key]));
            }
        }
        if (isset($rules['founding_until']) && strtotime((string) $rules['founding_until']) !== false) {
            $this->settings->set('rewards.founding_until', (string) $rules['founding_until']);
        }
        $this->audit->log('rewards.rules_changed', $by, [], $rules, $by);
    }

    /**
     * The idea shipped or the problem was confirmed: thank the person who sent it, once.
     */
    public function earned(Idea $idea): void
    {
        $reason = match (true) {
            $idea->kind === 'idea' && $idea->status === 'shipped' => 'idea_shipped',
            $idea->kind === 'problem' && in_array($idea->status, ['confirmed', 'fixed'], true) => 'problem_confirmed',
            $idea->kind === 'security' && in_array($idea->status, ['confirmed', 'fixed'], true) => 'security_confirmed',
            default => null,
        };
        $user = $idea->user;
        if ($reason === null || $idea->rewarded_at !== null || $user === null) {
            return;
        }
        $rules = $this->rules();
        $given = (int) DB::table('ai_credit_entries')->where('user_id', $user->id)->whereIn('reason', ['idea_shipped', 'problem_confirmed', 'security_confirmed'])
            ->where('created_at', '>=', now()->startOfMonth())->sum('amount');
        $amount = min((int) $rules[$reason], max(0, (int) $rules['monthly_cap'] - $given));
        $idea->forceFill(['rewarded_at' => now()])->save();
        if ($amount > 0) {
            $this->give($user, $amount, $reason, $idea->title, null, $idea);
        }
        if ($user->founding_contributor_at === null && now()->lte(Carbon::parse((string) $rules['founding_until'])->endOfDay())) {
            $user->forceFill(['founding_contributor_at' => now()])->save();
        }
        if ($idea->kind === 'idea') {
            $idea->forceFill(['shoutout' => 'asked', 'shoutout_post' => $this->post($idea)])->save();
        }
        $user->notify(new RewardEarned($idea, $amount, $idea->kind === 'idea'));
    }

    /** HQ gives credits by hand, for a referral or anything else worth thanking. */
    public function give(User $user, int $amount, string $reason, ?string $note, ?User $by, ?Idea $idea = null): void
    {
        if ($amount < 1 || $amount > 10000) {
            throw ValidationException::withMessages(['amount' => 'Give between 1 and 10,000 credits.']);
        }
        DB::table('ai_credit_entries')->insert([
            'user_id' => $user->id, 'amount' => $amount, 'remaining' => $amount, 'reason' => $reason, 'note' => $note !== null ? mb_substr($note, 0, 200) : null,
            'idea_id' => $idea?->id, 'expires_at' => now()->addMonths((int) $this->rules()['credit_months']), 'created_by' => $by?->id, 'created_at' => now(),
        ]);
        $this->audit->log('credits.given', $user, [], ['amount' => $amount, 'reason' => $reason], $by);
    }

    public function balance(User $user): int
    {
        return (int) DB::table('ai_credit_entries')->where('user_id', $user->id)->where('remaining', '>', 0)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->sum('remaining');
    }

    /** One AI use beyond the allowance: the oldest credit goes first. */
    public function spend(User $user, string $note): bool
    {
        return DB::transaction(function () use ($user, $note): bool {
            $entry = DB::table('ai_credit_entries')->where('user_id', $user->id)->where('remaining', '>', 0)
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->orderBy('expires_at')->orderBy('id')->lockForUpdate()->first();
            if ($entry === null) {
                return false;
            }
            DB::table('ai_credit_entries')->where('id', $entry->id)->decrement('remaining');
            DB::table('ai_credit_entries')->insert(['user_id' => $user->id, 'amount' => -1, 'remaining' => 0, 'reason' => 'ai_use', 'note' => mb_substr($note, 0, 200), 'created_at' => now()]);

            return true;
        });
    }

    /** Daily: credits past their 12 months go, and the history says so. */
    public function expire(): int
    {
        $n = 0;
        foreach (DB::table('ai_credit_entries')->where('remaining', '>', 0)->whereNotNull('expires_at')->where('expires_at', '<=', now())->get() as $entry) {
            DB::table('ai_credit_entries')->where('id', $entry->id)->update(['remaining' => 0]);
            DB::table('ai_credit_entries')->insert(['user_id' => $entry->user_id, 'amount' => -$entry->remaining, 'remaining' => 0, 'reason' => 'expired', 'note' => 'Credits from '.Carbon::parse($entry->created_at)->format('M Y'), 'created_at' => now()]);
            $n++;
        }

        return $n;
    }

    /**
     * How each credit was earned and spent, newest first.
     *
     * @return list<array{at: string, amount: int, reason: string, note: string|null, expires_at: string|null}>
     */
    public function history(User $user): array
    {
        $history = [];
        foreach (DB::table('ai_credit_entries')->where('user_id', $user->id)->latest('id')->limit(100)->get() as $e) {
            $history[] = ['at' => Carbon::parse($e->created_at)->toIso8601String(), 'amount' => (int) $e->amount, 'reason' => (string) $e->reason,
                'note' => is_string($e->note) ? $e->note : null, 'expires_at' => $e->expires_at !== null && $e->amount > 0 ? Carbon::parse($e->expires_at)->toIso8601String() : null];
        }

        return $history;
    }

    /** The sender answers "Can we thank you publicly?". */
    public function answerShoutout(Idea $idea, User $user, bool $yes): void
    {
        if ($idea->user_id !== $user->id || $idea->shoutout === null) {
            throw ValidationException::withMessages(['shoutout' => 'There is nothing to answer here.']);
        }
        $idea->forceFill(['shoutout' => $yes ? 'yes' : 'no'])->save();
        $this->audit->log('idea.shoutout_'.($yes ? 'yes' : 'no'), $idea, [], [], $user);
    }

    /**
     * Top contributors this quarter who said yes to being thanked publicly.
     *
     * @return list<array{name: string, ideas: int}>
     */
    public function wall(string $audience): array
    {
        return array_values(DB::table('ideas')->join('users', 'users.id', '=', 'ideas.user_id')->where('ideas.audience', $audience)->where('ideas.shoutout', 'yes')
            ->where('ideas.shipped_at', '>=', now()->startOfQuarter())->groupBy('users.id', 'users.name')->orderByRaw('count(*) desc')->limit(10)
            ->get(['users.name', DB::raw('count(*) as ideas')])->map(fn ($r): array => ['name' => (string) strtok((string) $r->name, ' '), 'ideas' => (int) $r->ideas])->all());
    }

    /** The ready-made thank-you post HQ shares, shown to the person before they agree. */
    private function post(Idea $idea): string
    {
        $first = (string) strtok((string) $idea->user?->name, ' ');
        $agency = $idea->agency_id !== null ? (string) DB::table('agencies')->where('id', $idea->agency_id)->value('name') : null;

        return "Thank you, {$first}".($agency ? " from {$agency}" : '').", for the idea behind \"{$idea->title}\", now live for everyone on ".Brand::name().'. '
            .'Everything we build goes to everyone, and many of the best ideas come from the people using it.';
    }
}
