<?php

namespace App\Domain\Agent;

use App\Domain\Agent\Models\CommissionSplit;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Pipeline;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Commission by stage, and the agent's take-home after the split the principal sets (Sprint 14.4,
 * decision 6). Tracking only: no invoices or trust accounting.
 *
 * - forecast: open prospects, weighted by stage (the Sprint 11 pipeline forecast);
 * - under contract: listings under offer;
 * - unconditional: sold, not yet settled;
 * - settled: settled this financial year (from 1 July).
 */
class Earnings
{
    public function __construct(private readonly Pipeline $pipeline) {}

    /** @return array{forecast: int, under_contract: int, unconditional: int, settled: int, split: float|null, take_home: array{forecast: int, under_contract: int, unconditional: int, settled: int}|null, deals: int} */
    public function forAgent(int $agencyId, int $userId): array
    {
        $deals = fn () => PipelineDeal::query()->withoutGlobalScopes()->where('agency_id', $agencyId)->where('agent_id', $userId);
        $sum = fn (string $stage, ?Carbon $since = null) => (int) $deals()->where('stage', $stage)->when($since, fn ($q) => $q->whereRaw('coalesce(stage_changed_at, updated_at) >= ?', [$since]))->get()
            ->sum(fn (PipelineDeal $d) => $d->commissionCents() ?? 0);
        $gross = [
            'forecast' => (int) $this->pipeline->forecast($deals()->whereNotIn('stage', ['under_offer', 'sold']))['weighted'],
            'under_contract' => $sum('under_offer'),
            'unconditional' => $sum('sold'),
            'settled' => $sum('settled', self::financialYearStart()),
        ];
        $split = self::split($agencyId, $userId);

        return $gross + [
            'split' => $split,
            'take_home' => $split === null ? null : array_map(fn (int $cents) => (int) round($cents * $split / 100), $gross),
            'deals' => $deals()->whereNotIn('stage', ['lost', 'settled'])->count(),
        ];
    }

    /** The agent's split today, or null when the principal hasn't set one. */
    public static function split(int $agencyId, int $userId): ?float
    {
        $percent = CommissionSplit::query()->where('agency_id', $agencyId)->where('user_id', $userId)->whereDate('from_date', '<=', now('Australia/Sydney')->toDateString())->orderByDesc('from_date')->orderByDesc('id')->value('percent');

        return $percent !== null ? (float) $percent : null;
    }

    public function setSplit(int $agencyId, int $userId, float $percent, User $by): void
    {
        CommissionSplit::query()->create(['agency_id' => $agencyId, 'user_id' => $userId, 'percent' => round($percent, 2), 'from_date' => now('Australia/Sydney')->toDateString(), 'set_by' => $by->id]);
    }

    public static function financialYearStart(): Carbon
    {
        $now = now('Australia/Sydney');

        return Carbon::parse(($now->month >= 7 ? $now->year : $now->year - 1).'-07-01 00:00:00', 'Australia/Sydney')->utc();
    }
}
