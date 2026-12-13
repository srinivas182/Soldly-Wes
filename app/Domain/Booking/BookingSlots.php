<?php

namespace App\Domain\Booking;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agent\Calendar\CalendarSync;
use App\Domain\Inspection\InspectionTimes;
use App\Domain\Leads\Models\Appraisal;
use App\Domain\Listing\Models\Inspection;
use Illuminate\Support\Carbon;

/**
 * An agent's free times for a kind of booking (Sprint 33.3): inside their working hours, after
 * the notice they need, and clear of their bookings, open homes, appraisals and the busy times in
 * their Google or Microsoft calendar (only busy blocks are read, never what they are). Appraisal
 * visits keep travel time either side.
 */
class BookingSlots
{
    /** Minutes between possible start times. */
    public const STEP = 15;

    /** Default working hours: weekdays 9 to 5, Saturday morning. */
    public const DEFAULT_HOURS = ['1' => [['09:00', '17:00']], '2' => [['09:00', '17:00']], '3' => [['09:00', '17:00']], '4' => [['09:00', '17:00']], '5' => [['09:00', '17:00']], '6' => [['09:00', '12:00']], '7' => []];

    public function settings(int $agencyId, int $userId): BookingSetting
    {
        $state = Agency::query()->whereKey($agencyId)->value('licence_state');

        $setting = BookingSetting::query()->firstOrCreate(['agency_id' => $agencyId, 'user_id' => $userId], [
            'enabled' => true, 'kinds' => array_keys(Booking::KINDS), 'hours' => self::DEFAULT_HOURS,
            'timezone' => InspectionTimes::forState(is_string($state) ? $state : null),
        ]);

        return $setting->wasRecentlyCreated ? $setting->refresh() : $setting; // the database's defaults (gaps, notice, days ahead)
    }

    /**
     * Free start times by day, for the next days_ahead days.
     *
     * @return list<array{date: string, label: string, slots: list<array{start: string, label: string}>}>
     */
    public function for(BookingSetting $setting, string $kind, ?int $ignoreBooking = null): array
    {
        if (! $setting->enabled || ! in_array($kind, $setting->kinds, true) || ! isset(Booking::MINUTES[$kind])) {
            return [];
        }
        $tz = $setting->timezone;
        $minutes = Booking::MINUTES[$kind];
        $earliest = now()->addHours($setting->notice_hours);
        $first = now($tz)->startOfDay();
        $last = $first->copy()->addDays($setting->days_ahead);
        $busy = $this->busy($setting, $first->copy()->utc(), $last->copy()->endOfDay()->utc(), $ignoreBooking);
        $around = $kind === 'appraisal' ? $setting->travel_minutes : $setting->buffer_minutes;

        $days = [];
        for ($day = $first->copy(); $day->lte($last); $day->addDay()) {
            $slots = [];
            /** @var list<array{0: string, 1: string}> $ranges */
            $ranges = (array) ($setting->hours[$day->dayOfWeekIso] ?? []);
            foreach ($ranges as [$from, $to]) {
                $start = Carbon::parse($day->toDateString().' '.$from, $tz);
                $end = Carbon::parse($day->toDateString().' '.$to, $tz);
                for ($t = $start->copy(); $t->copy()->addMinutes($minutes)->lte($end); $t->addMinutes(self::STEP)) {
                    if ($t->lt($earliest)) {
                        continue;
                    }
                    $from_ = $t->copy()->utc()->subMinutes($around);
                    $to_ = $t->copy()->utc()->addMinutes($minutes + $around);
                    $clash = false;
                    foreach ($busy as [$bStart, $bEnd]) {
                        if ($bStart->lt($to_) && $bEnd->gt($from_)) {
                            $clash = true;
                            break;
                        }
                    }
                    if (! $clash) {
                        $slots[] = ['start' => $t->copy()->utc()->toIso8601String(), 'label' => $t->format('g:ia')];
                    }
                }
            }
            if ($slots !== []) {
                $days[] = ['date' => $day->toDateString(), 'label' => $day->format('D j M'), 'slots' => $slots];
            }
        }

        return $days;
    }

    public function isFree(BookingSetting $setting, string $kind, Carbon $start, ?int $ignoreBooking = null): bool
    {
        $iso = $start->copy()->utc()->toIso8601String();
        foreach ($this->for($setting, $kind, $ignoreBooking) as $day) {
            foreach ($day['slots'] as $slot) {
                if ($slot['start'] === $iso) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Everything that already takes the agent's time, with its own padding.
     *
     * @return list<array{0: Carbon, 1: Carbon}>
     */
    private function busy(BookingSetting $setting, Carbon $from, Carbon $to, ?int $ignoreBooking): array
    {
        $out = [];
        foreach (Booking::query()->where('user_id', $setting->user_id)->where('status', 'booked')->where('starts_at', '<', $to)->where('ends_at', '>', $from)
            ->when($ignoreBooking !== null, fn ($q) => $q->whereKeyNot($ignoreBooking))->get() as $b) {
            $pad = $b->kind === 'appraisal' ? $setting->travel_minutes : 0; // the new booking adds its own buffer
            $out[] = [$b->starts_at->copy()->subMinutes($pad), $b->ends_at->copy()->addMinutes($pad)];
        }
        foreach (Inspection::query()->where('host_user_id', $setting->user_id)->whereNull('cancelled_at')->where('starts_at', '<', $to)->where('ends_at', '>', $from)->get() as $i) {
            $out[] = [$i->starts_at->copy()->subMinutes($setting->travel_minutes), $i->ends_at->copy()->addMinutes($setting->travel_minutes)];
        }
        $bookedAppraisals = Booking::query()->where('user_id', $setting->user_id)->whereNotNull('appraisal_id')->pluck('appraisal_id')->all();
        foreach (Appraisal::query()->where('agent_id', $setting->user_id)->whereNull('cancelled_at')->whereNull('outcome')->whereNotIn('id', $bookedAppraisals)
            ->where('starts_at', '<', $to)->get() as $a) {
            $out[] = [$a->starts_at->copy()->subMinutes($setting->travel_minutes), $a->starts_at->copy()->addMinutes($a->minutes + $setting->travel_minutes)];
        }
        foreach (CalendarSync::busy($setting->user_id, $from, $to) as $e) {
            $out[] = [$e->starts_at->copy(), $e->ends_at->copy()];
        }

        return $out;
    }
}
