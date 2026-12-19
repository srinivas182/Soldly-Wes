<?php

namespace App\Domain\Ai\Bot;

use App\Domain\Ai\Bot\Models\DemoBooking;
use App\Domain\Ai\Bot\Notifications\DemoBooked;
use App\Domain\Shared\Settings\Settings;
use App\Support\Brand;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Soldly's own demo calendar (Sprint 39.2, owner decision 4): demos booked from soldsolo.com.au.
 * HQ sets the hours, the length and who is told; times are Sydney time.
 */
class DemoCalendar
{
    public const TZ = 'Australia/Sydney';

    public const DEFAULTS = ['minutes' => 30, 'notice_hours' => 4, 'days_ahead' => 14, 'hours' => ['1' => ['09:00', '17:00'], '2' => ['09:00', '17:00'], '3' => ['09:00', '17:00'], '4' => ['09:00', '17:00'], '5' => ['09:00', '17:00']]];

    public function __construct(private readonly Settings $settings) {}

    /** @return array{minutes: int, notice_hours: int, days_ahead: int, hours: array<int|string, mixed>, email: string} */
    public function config(): array
    {
        $set = (array) $this->settings->get('demo.calendar', []);

        return [
            'minutes' => max(15, (int) ($set['minutes'] ?? self::DEFAULTS['minutes'])),
            'notice_hours' => max(0, (int) ($set['notice_hours'] ?? self::DEFAULTS['notice_hours'])),
            'days_ahead' => max(1, min(60, (int) ($set['days_ahead'] ?? self::DEFAULTS['days_ahead']))),
            'hours' => is_array($set['hours'] ?? null) ? $set['hours'] : self::DEFAULTS['hours'],
            'email' => (string) ($set['email'] ?? config('soldly.contact.enquiries_email')),
        ];
    }

    /** The demo hours in words, e.g. "Monday 10:00am to 4:00pm; ... Saturday and Sunday: no demos." */
    public function hoursSentence(): string
    {
        $hours = $this->config()['hours'];
        $open = [];
        $closed = [];
        foreach ([1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'] as $iso => $day) {
            $range = $hours[$iso] ?? $hours[(string) $iso] ?? null;
            if (is_array($range) && is_string($range[0] ?? null) && is_string($range[1] ?? null)) {
                $open[] = $day.' '.Carbon::parse($range[0])->format('g:ia').' to '.Carbon::parse($range[1])->format('g:ia');
            } else {
                $closed[] = $day;
            }
        }
        if ($open === []) {
            return 'No demo times are open at the moment.';
        }

        return implode('; ', $open).'.'.($closed !== [] ? ' No demos on '.implode(', ', $closed).'.' : '');
    }

    /**
     * Free start times by day.
     *
     * @return list<array{date: string, label: string, slots: list<array{start: string, label: string}>}>
     */
    public function slots(): array
    {
        $c = $this->config();
        $earliest = now()->addHours($c['notice_hours']);
        $taken = DemoBooking::query()->where('status', 'booked')->where('starts_at', '>=', now()->subDay())->get(['starts_at', 'ends_at']);
        $days = [];
        for ($day = now(self::TZ)->startOfDay(), $i = 0; $i <= $c['days_ahead']; $i++, $day = $day->copy()->addDay()) {
            $range = $c['hours'][$day->dayOfWeekIso] ?? null;
            if (! is_array($range) || ! is_string($range[0] ?? null) || ! is_string($range[1] ?? null)) {
                continue;
            }
            $slots = [];
            for ($t = $day->copy()->setTimeFromTimeString($range[0]); $t->copy()->addMinutes($c['minutes'])->lte($day->copy()->setTimeFromTimeString($range[1])); $t = $t->copy()->addMinutes($c['minutes'])) {
                $end = $t->copy()->addMinutes($c['minutes']);
                if ($t->lt($earliest) || $taken->contains(fn (DemoBooking $b) => $b->starts_at->lt($end) && $b->ends_at->gt($t))) {
                    continue;
                }
                $slots[] = ['start' => $t->copy()->utc()->toIso8601String(), 'label' => $t->format('g:ia')];
            }
            if ($slots !== []) {
                $days[] = ['date' => $day->toDateString(), 'label' => $day->format('l j F'), 'slots' => $slots];
            }
        }

        return $days;
    }

    /** @param  array{name: string, email: string, phone?: string|null, agency_name?: string|null, notes?: string|null}  $person */
    public function book(Carbon $start, array $person, ?int $conversationId = null, ?int $enquiryId = null): DemoBooking
    {
        $c = $this->config();
        $start = $start->copy()->utc();
        $free = collect($this->slots())->flatMap(fn (array $d) => $d['slots'])->contains(fn (array $s) => Carbon::parse($s['start'])->equalTo($start));
        if (! $free) {
            throw ValidationException::withMessages(['starts_at' => 'That time has just gone. Choose another.']);
        }
        $booking = DB::transaction(fn (): DemoBooking => DemoBooking::query()->create([
            'bot_conversation_id' => $conversationId, 'partner_enquiry_id' => $enquiryId, 'name' => $person['name'], 'email' => $person['email'],
            'phone' => $person['phone'] ?? null, 'agency_name' => $person['agency_name'] ?? null, 'notes' => $person['notes'] ?? null,
            'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes($c['minutes']), 'token' => Str::random(40),
        ]));
        Notification::route('mail', $booking->email)->notify(new DemoBooked($booking, forVisitor: true));
        Notification::route('mail', $c['email'])->notify(new DemoBooked($booking, forVisitor: false));

        return $booking;
    }

    /** A calendar file for the invite. */
    public function ics(DemoBooking $b): string
    {
        $f = fn (Carbon $t) => $t->copy()->utc()->format('Ymd\THis\Z');
        $summary = str_replace([',', ';'], ['\\,', '\;'], Brand::name().' demo');

        return implode("\r\n", ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//'.Brand::name().'//Demo//EN', 'METHOD:PUBLISH', 'BEGIN:VEVENT',
            'UID:demo-'.$b->id.'@'.Brand::domain(), 'DTSTAMP:'.$f(now()), 'DTSTART:'.$f($b->starts_at), 'DTEND:'.$f($b->ends_at),
            'SUMMARY:'.$summary, 'DESCRIPTION:We\'ll call you on the number you gave, or send a video link before the time.', 'END:VEVENT', 'END:VCALENDAR']);
    }
}
