<?php

namespace App\Domain\Partners;

use App\Domain\Partners\Models\Partner;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Partner numbers for HQ and leaderboards (Sprint 40.4): clicks, leads, trials, converted, active
 * and commission, per partner, for a period (or all time), filtered by agency or kind.
 */
class PartnerStats
{
    /**
     * @param  array{agency_id?: int|null, kind?: string|null, search?: string|null, from?: Carbon|null}  $filters
     * @return Collection<int, array{id: int, name: string, kind: string, agency: string|null, code: string, status: string, rate: float|null, clicks: int, leads: int, trials: int, converted: int, active: int, earned_cents: int, paid_cents: int}>
     */
    public function rows(array $filters = [], int $limit = 200): Collection
    {
        $from = $filters['from'] ?? null;
        $clicks = DB::table('partner_clicks')->when($from, fn ($q) => $q->where('created_at', '>=', $from))->selectRaw('partner_id, count(*) as n')->groupBy('partner_id');
        $refs = DB::table('partner_referrals')->when($from, fn ($q) => $q->where('created_at', '>=', $from))
            ->selectRaw('partner_id, count(*) as leads, count(trial_at) as trials, count(converted_at) as converted, sum(case when converted_at is not null and cancelled_at is null then 1 else 0 end) as active')
            ->groupBy('partner_id');
        $money = DB::table('partner_commissions')->when($from, fn ($q) => $q->where('created_at', '>=', $from))
            ->selectRaw("partner_id, sum(amount_cents) as earned, sum(case when status = 'paid' then amount_cents else 0 end) as paid")->groupBy('partner_id');

        $agencyId = $filters['agency_id'] ?? null;
        $kind = $filters['kind'] ?? null;
        $search = $filters['search'] ?? null;
        $query = Partner::query()->with(['agency', 'user'])
            ->leftJoinSub($clicks, 'c', 'c.partner_id', '=', 'partners.id')
            ->leftJoinSub($refs, 'r', 'r.partner_id', '=', 'partners.id')
            ->leftJoinSub($money, 'm', 'm.partner_id', '=', 'partners.id')
            ->select('partners.*')
            ->selectRaw('coalesce(c.n, 0) as clicks, coalesce(r.leads, 0) as leads, coalesce(r.trials, 0) as trials, coalesce(r.converted, 0) as converted, coalesce(r.active, 0) as active_n, coalesce(m.earned, 0) as earned, coalesce(m.paid, 0) as paid')
            ->when($agencyId !== null, fn ($q) => $q->where('partners.agency_id', $agencyId))
            ->when($kind !== null && $kind !== '', fn ($q) => $q->where('partners.kind', $kind))
            ->when(filled($search), function ($q) use ($search): void {
                $s = '%'.mb_strtolower((string) $search).'%';
                $q->where(fn ($w) => $w->whereRaw('lower(partners.code) like ?', [$s])
                    ->orWhereHas('agency', fn ($a) => $a->whereRaw('lower(name) like ?', [$s]))
                    ->orWhereHas('user', fn ($u) => $u->whereRaw('lower(name) like ?', [$s])->orWhereRaw('lower(email) like ?', [$s])));
            })
            ->orderByRaw('coalesce(m.earned, 0) desc, coalesce(r.converted, 0) desc, coalesce(r.leads, 0) desc, coalesce(c.n, 0) desc, partners.id')
            ->limit($limit);

        return $query->get()->map(fn (Partner $p) => [
            'id' => $p->id, 'name' => $p->displayName(), 'kind' => $p->kind, 'agency' => $p->agency?->name, 'code' => $p->code, 'status' => $p->status, 'rate' => $p->rate_percent,
            'clicks' => (int) $p->getAttribute('clicks'), 'leads' => (int) $p->getAttribute('leads'), 'trials' => (int) $p->getAttribute('trials'),
            'converted' => (int) $p->getAttribute('converted'), 'active' => (int) $p->getAttribute('active_n'),
            'earned_cents' => (int) $p->getAttribute('earned'), 'paid_cents' => (int) $p->getAttribute('paid'),
        ])->values();
    }

    /** @return array{clicks: int, leads: int, trials: int, converted: int, active: int, earned_cents: int, paid_cents: int, partners_with_referrals: int} */
    public function totals(?Carbon $from = null): array
    {
        $refs = DB::table('partner_referrals')->when($from, fn ($q) => $q->where('created_at', '>=', $from));
        $money = DB::table('partner_commissions')->when($from, fn ($q) => $q->where('created_at', '>=', $from));

        return [
            'clicks' => DB::table('partner_clicks')->when($from, fn ($q) => $q->where('created_at', '>=', $from))->count(),
            'leads' => (clone $refs)->count(),
            'trials' => (clone $refs)->whereNotNull('trial_at')->count(),
            'converted' => (clone $refs)->whereNotNull('converted_at')->count(),
            'active' => (clone $refs)->whereNotNull('converted_at')->whereNull('cancelled_at')->count(),
            'earned_cents' => (int) (clone $money)->sum('amount_cents'),
            'paid_cents' => (int) (clone $money)->where('status', 'paid')->sum('amount_cents'),
            'partners_with_referrals' => (clone $refs)->distinct('partner_id')->count('partner_id'),
        ];
    }
}
