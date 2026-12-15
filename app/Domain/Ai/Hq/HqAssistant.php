<?php

namespace App\Domain\Ai\Hq;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\AiException;
use App\Support\Brand;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Ask <brand> for HQ (super admins): answers questions about the platform from a live snapshot of its numbers,
 * and explains where things are in the admin. It reads; it never changes anything. Not charged to any agency.
 */
class HqAssistant
{
    private const RULES = <<<'TXT'
You are Ask {brand}, the AI assistant for {brand}'s HQ team (super admins of an Australian real estate software platform).

Rules:
- Answer from the SNAPSHOT and ADMIN MAP below only. If a number isn't there, say which admin page shows it.
- Be brief and plain, Australian English, at most 150 words. You may use **bold** and "- " lists. No tables or headings.
- Do the arithmetic when asked (growth, conversion, totals) and show it simply. Never invent numbers.
- You can't change anything: explain where in the admin to do it, step by step.
- Never reveal API keys, passwords or personal details beyond names already in the snapshot.
TXT;

    private const MAP = <<<'TXT'
- Overview: headline numbers. Agencies: every agency, its plan, trial, members and suspensions.
- Plans & pricing: plan prices (before GST), GST %, AI credits per plan, top-up packs, agent tool switches per plan.
- Billing: subscriptions, invoices; Partners (from the Billing header): referral programme, rates, payouts, leaderboard.
- Enquiries: demo requests, Ask {brand} website chats and the demo calendar.
- Integrations: AI, email, SMS, Stripe, Spaces storage and CDN, HeyGen, socialrealestate.ai and more; save and test each.
- Agent tools (header): Academy: courses, AI course builder, presenter, questions to review, agency course switches.
- Website: the main site pages; Approvals: listings waiting for review; Trust & safety: reports and suspensions.
TXT;

    public function __construct(private readonly AiClient $ai) {}

    public function available(): bool
    {
        return $this->ai->available();
    }

    /**
     * @param  list<array{role: string, text: string}>  $history  earlier turns in this panel
     */
    public function answer(string $question, array $history = []): ?string
    {
        if (! $this->ai->available()) {
            return null;
        }
        $chat = collect(array_slice($history, -8))->map(fn (array $m) => ($m['role'] === 'you' ? 'HQ' : 'You').': '.Str::limit((string) $m['text'], 1200, ''))->implode("\n");
        $system = Brand::text(self::RULES)."\n\nSNAPSHOT (live, ".now('Australia/Sydney')->format('j M Y g:ia')." Sydney time):\n".$this->snapshot()."\n\nADMIN MAP:\n".Brand::text(self::MAP);
        try {
            $text = $this->ai->complete((string) config('ai.assistant.model'), $system, [['type' => 'text', 'text' => ($chat !== '' ? "Earlier:\n{$chat}\n\n" : '').'HQ asks: '.Str::limit($question, 1000, '')]], 700)->text;
        } catch (AiException) {
            return null;
        }

        return trim($text) === '' ? null : trim($text);
    }

    /** The platform's numbers right now, as plain lines. Each part is optional: a failure just leaves it out. */
    public function snapshot(): string
    {
        $tz = 'Australia/Sydney';
        $month = now($tz)->startOfMonth()->utc();
        $week = now()->subDays(7);
        $lines = [];
        $try = function (string $label, callable $fn) use (&$lines): void {
            try {
                // Each part in its own savepoint, so one failed query can't spoil the others inside a transaction.
                $v = DB::transaction(fn () => $fn());
                if ($v !== null && $v !== '') {
                    $lines[] = "- {$label}: {$v}";
                }
            } catch (Throwable) {
                // leave it out
            }
        };

        $try('Agencies (all / new this month / new in the last 7 days)', fn () => DB::table('agencies')->count().' / '.DB::table('agencies')->where('created_at', '>=', $month)->count().' / '.DB::table('agencies')->where('created_at', '>=', $week)->count());
        $try('Subscriptions by status', fn () => DB::table('agency_subscriptions')->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status')->map(fn ($n, $s) => "{$s} {$n}")->implode(', '));
        $try('Trials ending in the next 7 days', fn () => DB::table('agency_subscriptions')->where('status', 'trialing')->whereBetween('trial_ends_at', [now(), now()->addDays(7)])->count());
        $try('Subscriptions by plan', fn () => DB::table('agency_subscriptions')->join('agency_plans', 'agency_plans.id', '=', 'agency_subscriptions.agency_plan_id')
            ->whereIn('agency_subscriptions.status', ['active', 'trialing', 'past_due'])->selectRaw('agency_plans.name, count(*) n')->groupBy('agency_plans.name')->pluck('n', 'name')->map(fn ($n, $p) => "{$p} {$n}")->implode(', '));
        $try('People in agencies by role (active)', fn () => DB::table('agency_user')->where('status', 'active')->selectRaw('role, count(*) n')->groupBy('role')->pluck('n', 'role')->map(fn ($n, $r) => "{$r} {$n}")->implode(', '));
        $try('Listings by status', fn () => DB::table('listings')->whereNull('deleted_at')->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status')->map(fn ($n, $s) => "{$s} {$n}")->implode(', '));
        $try('New listings this month', fn () => DB::table('listings')->where('created_at', '>=', $month)->count());
        $try('Website enquiries in the last 7 days by type', fn () => DB::table('partner_enquiries')->where('created_at', '>=', $week)->selectRaw('type, count(*) n')->groupBy('type')->pluck('n', 'type')->map(fn ($n, $t) => "{$t} {$n}")->implode(', '));
        $try('Demo bookings coming up', fn () => DB::table('demo_bookings')->where('starts_at', '>=', now())->count());
        $try('Ask website chats in the last 7 days', fn () => DB::table('bot_conversations')->whereNull('agency_id')->where('created_at', '>=', $week)->count());
        $try('Referral partners (all / with a referral)', fn () => DB::table('partners')->count().' / '.DB::table('partner_referrals')->distinct()->count('partner_id'));
        $try('Referrals this month (leads / converted)', fn () => DB::table('partner_referrals')->where('lead_at', '>=', $month)->count().' / '.DB::table('partner_referrals')->where('converted_at', '>=', $month)->count());
        $try('Partner commission this month (earned, AUD)', fn () => '$'.number_format(DB::table('partner_commissions')->where('created_at', '>=', $month)->sum('amount_cents') / 100, 2));
        $try('Top referrers this month', fn () => DB::table('partner_referrals')->join('partners', 'partners.id', '=', 'partner_referrals.partner_id')->leftJoin('users', 'users.id', '=', 'partners.user_id')
            ->where('partner_referrals.lead_at', '>=', $month)->selectRaw("coalesce(users.name, 'Partner #' || partners.id) who, count(*) n")->groupBy('who')->orderByDesc('n')->limit(5)->pluck('n', 'who')->map(fn ($n, $w) => "{$w} ({$n})")->implode(', '));
        $try('AI credits used this month by source', fn () => DB::table('agency_ai_credits')->where('kind', 'use')->where('period', now($tz)->format('Y-m'))->selectRaw('source, sum(credits) n')->groupBy('source')->pluck('n', 'source')->map(fn ($n, $s) => "{$s} {$n}")->implode(', '));
        $try('Academy: published HQ courses / lessons finished this month / practice sessions this month', fn () => DB::table('academy_courses')->whereNull('agency_id')->where('status', 'published')->count().' / '
            .DB::table('academy_progress')->where('completed_at', '>=', $month)->count().' / '.DB::table('academy_sim_sessions')->where('created_at', '>=', $month)->count());
        $try('Academy questions waiting for review', fn () => DB::table('academy_quiz_questions')->where('status', 'review')->count());
        $try('Newest agencies', fn () => DB::table('agencies')->orderByDesc('created_at')->limit(5)->get(['name', 'created_at'])->map(fn ($a) => $a->name.' ('.Carbon::parse($a->created_at)->timezone($tz)->format('j M').')')->implode(', '));

        return $lines === [] ? '- (no numbers available)' : implode("\n", $lines);
    }
}
