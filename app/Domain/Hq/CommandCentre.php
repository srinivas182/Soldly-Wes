<?php

namespace App\Domain\Hq;

use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Ai\AiClients;
use App\Domain\Analytics\RevenueReport;
use App\Domain\Marketing\Analytics\FunnelEvent;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Models\ListingPortalState;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * HQ's command centre (Sprint 59.3): trends, trials ending, platform health and this month's funnel, on top of the
 * work queue. Every figure comes from records already kept; nothing is estimated.
 */
class CommandCentre
{
    public function __construct(private readonly RevenueReport $revenue) {}

    /** @return array<string, mixed> */
    public function summary(): array
    {
        return [
            'trend' => $this->trend(),
            'trials' => $this->trials(),
            'health' => $this->health(),
            'funnel' => $this->funnel(),
        ];
    }

    /**
     * Monthly recurring revenue and paying agencies at the end of each of the last 12 months (null before records began).
     *
     * @return array{mrr: list<int|null>, paying: list<int|null>, months: list<string>}
     */
    private function trend(): array
    {
        $rows = $this->revenue->monthly(12);

        return [
            'months' => array_values(array_map(fn (array $r): string => (string) $r['month'], $rows)),
            'mrr' => array_values(array_map(fn (array $r): ?int => $r['mrr_cents'] === null ? null : (int) $r['mrr_cents'], $rows)),
            'paying' => array_values(array_map(fn (array $r): ?int => $r['paying_agencies'] === null ? null : (int) $r['paying_agencies'], $rows)),
        ];
    }

    /** @return array{ending_7_days: int, no_card: int, list: list<array<string, mixed>>} */
    private function trials(): array
    {
        $soon = AgencySubscription::query()->where('status', SubscriptionStatus::Trialing)->whereBetween('trial_ends_at', [now(), now()->addDays(14)])
            ->with(['agency', 'plan'])->orderBy('trial_ends_at')->get();
        $week = $soon->filter(fn (AgencySubscription $s) => $s->trial_ends_at !== null && $s->trial_ends_at->lte(now()->addDays(7)));

        return [
            'ending_7_days' => $week->count(),
            'no_card' => $week->filter(fn (AgencySubscription $s) => ! $s->hasCard())->count(),
            'list' => $soon->take(5)->map(fn (AgencySubscription $s): array => [
                'agency_id' => $s->agency_id,
                'name' => $s->agency->name ?? '–',
                'plan' => $s->plan->name ?? null,
                'days_left' => $s->trialDaysLeft(),
                'has_card' => $s->hasCard(),
                'people' => DB::table('agency_user')->where('agency_id', $s->agency_id)->count(),
                'listings' => DB::table('listings')->where('agency_id', $s->agency_id)->count(),
            ])->values()->all(),
        ];
    }

    /** @return list<array{label: string, ok: bool, text: string, href: string}> */
    private function health(): array
    {
        $mailer = (string) config('mail.default');
        if ($mailer === 'demo') {
            $mailer = (string) config('soldly.demo.mailer');
        }
        $sending = ! in_array($mailer, ['log', 'array', ''], true);
        $rejected = ListingPortalState::query()->where('status', PortalListingStatus::Rejected->value)->count();
        $stuck = ListingPortalState::query()->where('status', PortalListingStatus::Queued->value)->where('updated_at', '<', now()->subHours(6))->count();
        $backup = $this->backup();

        return [
            ['label' => 'Email', 'ok' => $sending, 'text' => $sending ? 'Sending with '.ucfirst($mailer) : 'Not set up', 'href' => '/admin/integrations'],
            ['label' => 'AI', 'ok' => AiClients::real(), 'text' => AiClients::real() ? 'Claude is connected' : 'Sample answers only', 'href' => '/admin/integrations'],
            ['label' => 'Portal feeds', 'ok' => $rejected + $stuck === 0, 'text' => $rejected + $stuck === 0 ? 'No problems' : ($rejected + $stuck).' listings need a look', 'href' => '/admin/portals'],
            ['label' => 'Backups', 'ok' => $backup === 'ok', 'text' => match ($backup) {
                'ok' => 'Last night’s backup worked', 'stale' => 'Last backup is old or failed', default => 'No backup report yet',
            }, 'href' => '/admin/integrations'],
        ];
    }

    /** The nightly backup's own report (the same file the health check reads). */
    private function backup(): string
    {
        $file = (string) config('soldly.backups.status_file');
        if ($file === '' || ! is_readable($file)) {
            return 'unknown';
        }
        try {
            $status = json_decode((string) file_get_contents($file), true);
            $at = is_array($status) && is_string($status['finished_at'] ?? null) ? strtotime($status['finished_at']) : false;

            return $at !== false && ($status['ok'] ?? false) === true && now()->getTimestamp() - $at <= 30 * 3600 ? 'ok' : 'stale';
        } catch (Throwable) {
            return 'stale';
        }
    }

    /**
     * The agency funnel over the last 30 days: unique visits to the agency site, demo or trial asks, trials started,
     * and trials that became paying.
     *
     * @return list<array{label: string, value: int}>
     */
    private function funnel(): array
    {
        $since = now()->subDays(30);
        $visits = fn (string $event): int => (int) FunnelEvent::query()->where('created_at', '>=', $since)->where('event', $event)->distinct()->count('visitor');

        return [
            ['label' => 'Agency site visits', 'value' => $visits('platform_view')],
            ['label' => 'Demos or trials asked for', 'value' => $visits('demo_requested')],
            ['label' => 'Trials started', 'value' => $visits('agency_trial_started')],
            ['label' => 'Became paying', 'value' => AgencySubscription::query()->where('converted_at', '>=', $since)->count()],
        ];
    }
}
