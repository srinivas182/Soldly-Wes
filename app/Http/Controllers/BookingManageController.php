<?php

namespace App\Http\Controllers;

use App\Domain\Booking\Booking;
use App\Domain\Booking\Bookings;
use App\Domain\Booking\BookingSlots;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** The visitor's own booking page, from the link in their email: add to calendar, move or cancel (Sprint 33.3). */
class BookingManageController extends Controller
{
    public function __construct(private readonly Bookings $bookings, private readonly BookingSlots $slots) {}

    public static function routes(): void
    {
        Route::get('bookings/{token}.ics', [self::class, 'calendar'])->where('token', '[A-Za-z0-9]{40}')->name('bookings.ics');
        Route::get('bookings/{token}', [self::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->name('bookings.show');
        Route::post('bookings/{token}/move', [self::class, 'move'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:public-forms')->name('bookings.move');
        Route::post('bookings/{token}/cancel', [self::class, 'cancel'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:public-forms')->name('bookings.cancel');
    }

    public function show(string $token): Response
    {
        $booking = $this->find($token);
        $open = $booking->status === 'booked' && $booking->starts_at->isFuture();
        $setting = $this->slots->settings($booking->agency_id, $booking->user_id);

        return Inertia::render('booking/manage', [
            'booking' => [
                'token' => $booking->token, 'kind' => $booking->label(), 'agent' => $booking->agent->name, 'when' => $this->bookings->when($booking),
                'address' => $booking->address, 'status' => $booking->status, 'open' => $open,
            ],
            'days' => $open ? $this->slots->for($setting, $booking->kind, $booking->id) : [],
        ]);
    }

    public function move(Request $request, string $token): RedirectResponse
    {
        $data = $request->validate(['starts_at' => ['required', 'date']]);
        $this->bookings->move($this->find($token), Carbon::parse((string) $data['starts_at']), 'visitor');

        return back()->with('status', 'Moved. We’ve emailed you the new time.');
    }

    public function cancel(string $token): RedirectResponse
    {
        $this->bookings->cancel($this->find($token), 'visitor');

        return back()->with('status', 'Cancelled. Thanks for letting us know.');
    }

    public function calendar(string $token): \Illuminate\Http\Response
    {
        $booking = $this->find($token);
        $escape = fn (string $v): string => str_replace(['\\', ';', ',', "\n"], ['\\\\', '\;', '\,', '\n'], $v);
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//'.Brand::name().'//Bookings//EN', 'METHOD:PUBLISH', 'BEGIN:VEVENT',
            'UID:booking-'.$booking->id.'@'.Brand::domain(),
            'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
            'DTSTART:'.$booking->starts_at->copy()->utc()->format('Ymd\THis\Z'),
            'DTEND:'.$booking->ends_at->copy()->utc()->format('Ymd\THis\Z'),
            'SUMMARY:'.$escape($booking->label().' with '.$booking->agent->name),
            'LOCATION:'.$escape((string) ($booking->address ?? '')),
            'STATUS:'.($booking->status === 'cancelled' ? 'CANCELLED' : 'CONFIRMED'),
            'END:VEVENT', 'END:VCALENDAR',
        ];

        return response(implode("\r\n", $lines)."\r\n", 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Content-Disposition' => 'attachment; filename="booking.ics"']);
    }

    private function find(string $token): Booking
    {
        return Booking::query()->with(['agent', 'contact'])->where('token', $token)->firstOrFail();
    }
}
