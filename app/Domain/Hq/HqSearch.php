<?php

namespace App\Domain\Hq;

use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * "Find anything" for HQ (Sprint 59.1): agencies (by name, legal name, ABN, licence or email), people (by name or
 * email) and invoices (by number or buyer email). Platform staff only; the words searched are never logged.
 */
class HqSearch
{
    private const PER_GROUP = 6;

    /** @return list<array{group: string, items: array<int, array<string, mixed>>}> */
    public function search(string $q): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return [];
        }
        $like = '%'.addcslashes(mb_strtolower($q), '%_\\').'%';
        $digits = preg_replace('/\D/', '', $q) ?? '';

        $agencies = Agency::query()->where('is_sandbox', false)
            ->where(function (Builder $w) use ($like, $digits): void {
                $w->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(coalesce(legal_name, \'\')) like ?', [$like])
                    ->orWhereRaw('lower(coalesce(email, \'\')) like ?', [$like])->orWhereRaw('lower(coalesce(licence_number, \'\')) like ?', [$like]);
                if (strlen($digits) >= 5) {
                    $w->orWhereRaw("replace(coalesce(abn, ''), ' ', '') like ?", ['%'.$digits.'%']);
                }
            })->orderBy('name')->limit(self::PER_GROUP)->get()
            ->map(fn (Agency $a): array => ['label' => $a->name, 'detail' => trim(($a->licence_state ?? '').' '.($a->licence_number ?? '')) ?: null, 'href' => '/admin/agencies?agency='.$a->id])->values()->all();

        $people = User::query()->where(fn (Builder $w) => $w->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(email) like ?', [$like]))
            ->orderBy('name')->limit(self::PER_GROUP)->get()
            ->map(function (User $u): array {
                $agencyId = $u->memberships()->value('agency_id');

                return ['label' => $u->name, 'detail' => $u->email, 'href' => $agencyId !== null ? '/admin/agencies?agency='.$agencyId : '/admin/privacy?q='.urlencode($u->email)];
            })->values()->all();

        $invoices = Invoice::query()->where(fn (Builder $w) => $w->whereRaw('lower(number) like ?', [$like])->orWhereRaw('lower(buyer_email) like ?', [$like]))
            ->latest('id')->limit(self::PER_GROUP)->get()
            ->map(fn (Invoice $i): array => ['label' => 'Invoice '.$i->number, 'detail' => $i->buyer_name.' · $'.number_format($i->total_cents / 100, 2), 'href' => '/invoices/'.$i->public_id.'/pdf'])->values()->all();

        $groups = [];
        foreach (['Agencies' => $agencies, 'People' => $people, 'Invoices' => $invoices] as $group => $items) {
            if ($items !== []) {
                $groups[] = ['group' => $group, 'items' => $items];
            }
        }

        return $groups;
    }
}
