<?php

namespace App\Domain\Sale;

use App\Domain\Sale\Models\Sale;
use App\Domain\Sale\Models\SaleMilestone;
use App\Domain\Vault\Models\DisclosureLink;
use App\Domain\Vault\Models\Document;
use App\Domain\Vault\Models\DocumentShare;
use Illuminate\Support\Carbon;

/**
 * Works out the steps' dates from the contract: cooling-off in business days (skipping weekends
 * and the state's public holidays, ending 5pm local time), conditions in calendar days from the
 * accepted offer, and settlement from its settlement period. Dates a conveyancer, agent or seller
 * set themselves are never overwritten.
 */
class SaleDates
{
    public function recalculate(Sale $sale): void
    {
        $milestones = SaleMilestone::query()->where('sale_id', $sale->id)->get()->keyBy('key');
        $zone = (string) (config('sale.timezones.'.$sale->state) ?? 'Australia/Sydney');
        $signed = $milestones->get('contract_signed')?->done_at;
        $exchanged = $milestones->get('exchanged')?->done_at;
        // In NSW and the ACT the contract binds, and cooling-off starts, at exchange.
        $start = $milestones->has('exchanged') ? $exchanged : $signed;
        // SA: cooling-off starts once the contract is signed and the Form 1 has been served, whichever is later.
        if ($sale->state === 'SA' && $start !== null) {
            $served = self::form1Served($sale);
            $start = $served !== null && $served->gt($start) ? $served : $start;
        }

        $sale->forceFill(['contract_signed_at' => $signed, 'exchanged_at' => $exchanged])->save();
        if ($start === null) {
            return;
        }
        $local = $start->copy()->setTimezone($zone);
        $version = $sale->version;
        $days = [];
        foreach ($version->conditions ?? [] as $condition) {
            $days[$condition['type']] = (int) ($condition['days'] ?? 0);
        }

        $due = [];
        $cooling = (int) (config('sale.cooling_off_days.'.$sale->state) ?? 0);
        if ($cooling > 0 && $milestones->has('cooling_off_ends')) {
            $due['cooling_off_ends'] = self::addBusinessDays($local, $cooling, $sale->state)->setTime(17, 0);
        }
        $due['deposit_paid'] = self::addBusinessDays($local, (int) config('sale.deposit_days', 1), $sale->state)->setTime(17, 0);
        foreach (['finance_approved' => 'finance', 'building_pest' => 'building_pest', 'sale_of_home' => 'sale_of_home', 'other_condition' => 'other'] as $key => $type) {
            if ($milestones->has($key) && ($days[$type] ?? 0) > 0) {
                // A date that falls on a weekend or public holiday moves to the next business day,
                // as every state's standard contract says (Sprint 26.4).
                $date = $local->copy()->addDays($days[$type]);
                while (self::isHoliday($date, $sale->state)) {
                    $date->addDay();
                }
                $due[$key] = $date->setTime(17, 0);
            }
        }
        // Unconditional follows the latest condition date, using a date someone set over the worked-out one.
        $conditionDates = [];
        foreach (['cooling_off_ends', 'finance_approved', 'building_pest', 'sale_of_home', 'other_condition'] as $key) {
            $milestone = $milestones->get($key);
            if ($milestone !== null && $milestone->source !== 'worked_out' && $milestone->due_at !== null) {
                $conditionDates[] = $milestone->due_at->copy()->setTimezone($zone);
            } elseif (isset($due[$key])) {
                $conditionDates[] = $due[$key];
            }
        }
        if ($conditionDates !== []) {
            $due['unconditional'] = max($conditionDates)->copy();
        }
        if ($version?->settlement_days !== null) {
            $settle = $local->copy()->addDays($version->settlement_days);
            while (self::isHoliday($settle, $sale->state)) {
                $settle->addDay();
            }
            $due['settled'] = $settle->copy()->setTime(12, 0);
            $due['keys'] = $settle->copy()->setTime(17, 0);
            $due['clearance_certificate'] = $settle->copy()->setTime(9, 0);
            $due['settlement_booked'] = self::subBusinessDays($settle, 5, $sale->state)->setTime(17, 0);
            $sale->settlement_due_on = $settle->copy()->startOfDay();
        }
        if (isset($due['cooling_off_ends'])) {
            $sale->cooling_off_ends_at = $due['cooling_off_ends']->copy()->utc();
        }
        $sale->save();

        foreach ($due as $key => $at) {
            $milestone = $milestones->get($key);
            if ($milestone !== null && $milestone->source === 'worked_out') {
                $milestone->forceFill(['due_at' => $at->copy()->utc()])->save();
            }
        }
    }

    /** When the buyer was given the current Form 1 through SoldSolo, if they were. */
    public static function form1Served(Sale $sale): ?Carbon
    {
        if ($sale->buyer_contact_id === null) {
            return null;
        }
        $given = DocumentShare::query()
            ->whereIn('disclosure_link_id', DisclosureLink::query()->where('listing_id', $sale->listing_id)->where('contact_id', $sale->buyer_contact_id)->select('id'))
            ->whereIn('document_id', Document::query()->where('listing_id', $sale->listing_id)->where('kind', 'form_1')->select('id'))
            ->whereNull('superseded_at')->min('given_at');

        return $given === null ? null : Carbon::parse((string) $given);
    }

    public static function addBusinessDays(Carbon $from, int $days, string $state): Carbon
    {
        $date = $from->copy();
        while ($days > 0) {
            $date->addDay();
            if (! self::isHoliday($date, $state)) {
                $days--;
            }
        }

        return $date;
    }

    public static function subBusinessDays(Carbon $from, int $days, string $state): Carbon
    {
        $date = $from->copy();
        while ($days > 0) {
            $date->subDay();
            if (! self::isHoliday($date, $state)) {
                $days--;
            }
        }

        return $date;
    }

    /** A weekend or a public holiday in the state. */
    public static function isHoliday(Carbon $date, string $state): bool
    {
        if ($date->isWeekend()) {
            return true;
        }
        $day = $date->toDateString();

        return in_array($day, (array) config('sale.holidays.ALL'), true) || in_array($day, (array) config('sale.holidays.'.$state), true);
    }
}
