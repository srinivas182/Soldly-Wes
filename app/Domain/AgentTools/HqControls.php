<?php

namespace App\Domain\AgentTools;

use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Soldly HQ over the agent tools (Sprint 33.9): sending health per agency, with email marketing
 * paused automatically over the thresholds; switching an agency or agent off with a reason; usage
 * and revenue per agency and month; and the monthly charge for agents' own numbers.
 */
class HqControls
{
    /** Below this many emails in 30 days, rates say too little to act on. */
    public const MIN_SENDS = 200;

    public function __construct(private readonly Settings $settings, private readonly AuditLogger $audit) {}

    /** @return array{unsubscribe_percent: float, complaint_percent: float} */
    public function thresholds(): array
    {
        return ['unsubscribe_percent' => (float) $this->settings->get('health.unsubscribe_percent', 2.0), 'complaint_percent' => (float) $this->settings->get('health.complaint_percent', 0.3)];
    }

    /**
     * Each agency's last 30 days.
     *
     * @return list<array{agency_id: int, agency: string, sent: int, unsubscribe_percent: float, complaint_percent: float, failed_ads: int, overspend_ads: int, paused: string|null, switched_off: string|null}>
     */
    public function health(): array
    {
        $since = now()->subDays(30);
        $mail = DB::table('newsletter_recipients')->join('newsletters', 'newsletters.id', '=', 'newsletter_recipients.newsletter_id')->whereNotNull('newsletter_recipients.sent_at')
            ->where('newsletter_recipients.sent_at', '>=', $since)->selectRaw('newsletters.agency_id, count(*) as sent, count(newsletter_recipients.unsubscribed_at) as unsub, count(newsletter_recipients.complained_at) as complaints')
            ->groupBy('newsletters.agency_id')->get()->keyBy('agency_id');
        $campaign = DB::table('campaign_recipients')->join('campaign_items', 'campaign_items.id', '=', 'campaign_recipients.campaign_item_id')->join('campaigns', 'campaigns.id', '=', 'campaign_items.campaign_id')
            ->whereNotNull('campaign_recipients.sent_at')->where('campaign_recipients.sent_at', '>=', $since)
            ->selectRaw('campaigns.agency_id, count(*) as sent, count(campaign_recipients.unsubscribed_at) as unsub')->groupBy('campaigns.agency_id')->get()->keyBy('agency_id');
        $ads = DB::table('ad_campaigns')->where('updated_at', '>=', $since)->get(['agency_id', 'status', 'error', 'budget_cents', 'results']);
        $ids = collect([...$mail->keys(), ...$campaign->keys(), ...$ads->pluck('agency_id'), ...DB::table('tool_suspensions')->whereNull('lifted_at')->pluck('agency_id'),
            ...DB::table('agency_controls')->whereNotNull('sending_paused_at')->pluck('agency_id')])->map(fn ($id) => (int) $id)->unique();
        $names = Agency::query()->whereIn('id', $ids)->pluck('name', 'id');
        $tools = app(AgentTools::class);
        $out = [];
        foreach ($ids as $id) {
            $sent = (int) ($mail[$id]->sent ?? 0) + (int) ($campaign[$id]->sent ?? 0);
            $unsub = (int) ($mail[$id]->unsub ?? 0) + (int) ($campaign[$id]->unsub ?? 0);
            $agencyAds = $ads->where('agency_id', $id);
            $out[] = [
                'agency_id' => $id, 'agency' => (string) ($names[$id] ?? ''), 'sent' => $sent,
                'unsubscribe_percent' => $sent > 0 ? round($unsub / $sent * 100, 2) : 0.0,
                'complaint_percent' => $sent > 0 ? round((int) ($mail[$id]->complaints ?? 0) / $sent * 100, 2) : 0.0,
                'failed_ads' => $agencyAds->filter(fn ($a) => $a->status === 'failed' || ($a->error !== null && $a->error !== ''))->count(),
                'overspend_ads' => $agencyAds->filter(fn ($a) => (int) ((array) json_decode((string) ($a->results ?? '{}'), true))['spend_cents'] > (int) round($a->budget_cents * 1.05))->count(),
                'paused' => $tools->sendingPaused($id), 'switched_off' => $tools->suspended($id, null),
            ];
        }
        usort($out, fn (array $a, array $b) => [$b['complaint_percent'], $b['unsubscribe_percent']] <=> [$a['complaint_percent'], $a['unsubscribe_percent']]);

        return $out;
    }

    /** Daily: pause email marketing for agencies over a threshold. Returns how many were paused. */
    public function enforce(): int
    {
        $limits = $this->thresholds();
        $paused = 0;
        foreach ($this->health() as $row) {
            if ($row['paused'] !== null || $row['sent'] < self::MIN_SENDS) {
                continue;
            }
            $reason = match (true) {
                $row['complaint_percent'] > $limits['complaint_percent'] => "{$row['complaint_percent']}% of people marked emails as spam in 30 days (limit {$limits['complaint_percent']}%).",
                $row['unsubscribe_percent'] > $limits['unsubscribe_percent'] => "{$row['unsubscribe_percent']}% of people unsubscribed in 30 days (limit {$limits['unsubscribe_percent']}%).",
                default => null,
            };
            if ($reason !== null) {
                DB::table('agency_controls')->updateOrInsert(['agency_id' => $row['agency_id']], ['sending_paused_at' => now(), 'sending_paused_reason' => $reason, 'updated_at' => now(), 'created_at' => now()]);
                $this->audit->log('agency.sending_paused', Agency::query()->find($row['agency_id']), [], ['reason' => $reason], null);
                $paused++;
            }
        }

        return $paused;
    }

    public function setSending(Agency $agency, bool $paused, ?string $reason, User $by): void
    {
        DB::table('agency_controls')->updateOrInsert(['agency_id' => $agency->id], ['sending_paused_at' => $paused ? now() : null, 'sending_paused_reason' => $paused ? mb_substr((string) $reason, 0, 300) : null, 'updated_at' => now(), 'created_at' => now()]);
        $this->audit->log($paused ? 'agency.sending_paused' : 'agency.sending_resumed', $agency, [], ['reason' => $reason], $by);
    }

    public function switchOff(Agency $agency, ?User $agent, string $reason, User $by): void
    {
        DB::table('tool_suspensions')->insert(['agency_id' => $agency->id, 'user_id' => $agent?->id, 'reason' => mb_substr($reason, 0, 300), 'by' => $by->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->audit->log('agent_tools.switched_off', $agency, [], ['agent' => $agent?->id, 'reason' => $reason], $by);
    }

    public function switchOn(int $suspensionId, User $by): void
    {
        $row = DB::table('tool_suspensions')->where('id', $suspensionId)->whereNull('lifted_at')->first(['agency_id', 'user_id']);
        abort_if($row === null, 404);
        DB::table('tool_suspensions')->where('id', $suspensionId)->update(['lifted_at' => now(), 'updated_at' => now()]);
        $this->audit->log('agent_tools.switched_on', Agency::query()->find((int) $row->agency_id), [], ['agent' => $row->user_id], $by);
    }

    /**
     * Texts, own numbers, ad spend and margin for each agency in a month.
     *
     * @return list<array{agency_id: int, agency: string, texts: int, numbers: int, ad_spend_cents: int, ad_margin_cents: int}>
     */
    public function usage(string $period): array
    {
        [$start, $end] = [now('Australia/Sydney')->setDateFrom(Carbon::parse($period.'-01'))->startOfMonth()->utc(), now('Australia/Sydney')->setDateFrom(Carbon::parse($period.'-01'))->endOfMonth()->utc()];
        $texts = DB::table('message_usage')->whereNull('owner_user_id')->whereNotNull('agency_id')->where('period', $period)->groupBy('agency_id')->selectRaw('agency_id, sum(segments) as n')->pluck('n', 'agency_id');
        $numbers = DB::table('agent_numbers')->where('created_at', '<=', $end)->where(fn ($q) => $q->whereNull('released_at')->orWhere('released_at', '>=', $start))->groupBy('agency_id')->selectRaw('agency_id, count(*) as n')->pluck('n', 'agency_id');
        $ads = DB::table('ad_charges')->where('period', $period)->groupBy('agency_id')->selectRaw('agency_id, sum(spend_cents) as spend, sum(margin_cents) as margin')->get()->keyBy('agency_id');
        $ids = collect([...$texts->keys(), ...$numbers->keys(), ...$ads->keys()])->map(fn ($i) => (int) $i)->unique();
        $names = Agency::query()->whereIn('id', $ids)->pluck('name', 'id');
        $out = [];
        foreach ($ids as $id) {
            $out[] = ['agency_id' => $id, 'agency' => (string) ($names[$id] ?? ''), 'texts' => (int) ($texts[$id] ?? 0), 'numbers' => (int) ($numbers[$id] ?? 0),
                'ad_spend_cents' => (int) ($ads[$id]->spend ?? 0), 'ad_margin_cents' => (int) ($ads[$id]->margin ?? 0)];
        }

        return $out;
    }

    /** Monthly: each agency's own numbers at HQ's price (nothing when the price is $0). */
    public function billNumbers(string $period): int
    {
        $price = (int) $this->settings->get('messaging.number_cents', 0);
        if ($price <= 0 || ! app(StripeClient::class)->configured()) {
            return 0;
        }
        $billed = 0;
        foreach ($this->usage($period) as $row) {
            $agency = Agency::query()->find($row['agency_id']);
            if ($row['numbers'] === 0 || $agency === null || $agency->stripe_customer_id === null) {
                continue;
            }
            app(StripeClient::class)->post('/v1/invoiceitems', ['customer' => $agency->stripe_customer_id, 'amount' => $row['numbers'] * $price, 'currency' => 'aud',
                'description' => "Agents’ own text numbers ({$period}): {$row['numbers']} × $".number_format($price / 100, 2)], idempotencyKey: "soldly-numbers-{$agency->id}-{$period}");
            $billed++;
        }

        return $billed;
    }
}
