<?php

namespace App\Http\Controllers;

use App\Domain\Inspection\Feedback;
use App\Domain\Inspection\InspectionReport;
use App\Domain\Inspection\Inspections;
use App\Domain\Inspection\InspectionTimes;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pages buyers reach from links and QR codes: open-home check-in, their booking (calendar file and
 * cancel), feedback after the inspection, and the private seller's "share my inspection" page.
 */
class InspectionPublicController extends Controller
{
    public function __construct(private readonly Inspections $inspections) {}

    public function checkIn(Request $request, string $token): Response
    {
        $listing = $this->listing($token);
        $inspection = $this->inspections->current($listing);
        $code = is_string($request->query('a')) ? $request->query('a') : null;
        $agent = Inspections::agentFromCode($listing, $code); // Sprint 45.2

        return Inertia::render('inspection/check-in', [
            'token' => $token,
            'address' => $listing->displayAddress(),
            'inspection' => $inspection !== null ? InspectionTimes::label($inspection) : null,
            'privateSeller' => $listing->seller_id !== null,
            'kiosk' => false,
            'agent' => $agent !== null ? User::query()->whereKey($agent)->value('name') : null,
            'postUrl' => $agent !== null && $code !== null ? '/check-in/'.$token.'?a='.rawurlencode($code) : null,
        ]);
    }

    public function checkInStore(Request $request, string $token): RedirectResponse
    {
        $listing = $this->listing($token);
        $inspection = $this->inspections->current($listing);
        abort_if($inspection === null, 422, 'There is no inspection on now.');
        $agent = Inspections::agentFromCode($listing, is_string($request->query('a')) ? $request->query('a') : null);
        $this->inspections->checkIn($inspection, self::validated($request), 'qr', $agent);

        return back()->with('status', 'Thanks, you are checked in. Enjoy the inspection.');
    }

    public function booking(string $token): Response
    {
        $booking = $this->findBooking($token);
        $inspection = $booking->inspection;

        return Inertia::render('inspection/booking', [
            'token' => $token,
            'status' => $booking->status,
            'when' => $inspection !== null ? InspectionTimes::label($inspection) : '',
            'where' => InspectionTimes::where($inspection?->listing),
            'cancelled' => $inspection?->cancelled_at !== null,
        ]);
    }

    public function cancel(string $token): RedirectResponse
    {
        $booking = $this->findBooking($token);
        if ($booking->status === 'booked') {
            $this->inspections->cancelBooking($booking);
        }

        return back()->with('status', 'Your booking is cancelled. Thanks for letting us know.');
    }

    /** A calendar file for the booking. */
    public function calendar(string $token): HttpResponse
    {
        $booking = $this->findBooking($token);
        $inspection = $booking->inspection;
        abort_if($inspection === null, 404);
        $listing = $inspection->listing;
        $escape = fn (string $s) => str_replace(['\\', ';', ',', "\n"], ['\\\\', '\;', '\,', '\n'], $s);
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//'.Brand::name().'//Inspections//EN', 'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:inspection-'.$inspection->id.'-'.$booking->id.'@'.Brand::domain(),
            'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
            'DTSTART:'.$inspection->starts_at->copy()->utc()->format('Ymd\THis\Z'),
            'DTEND:'.$inspection->ends_at->copy()->utc()->format('Ymd\THis\Z'),
            'SUMMARY:'.$escape('Inspection: '.($listing?->displayAddress() ?? 'property')),
            'LOCATION:'.$escape(InspectionTimes::where($listing)),
            'STATUS:'.($inspection->cancelled_at !== null || $booking->status === 'cancelled' ? 'CANCELLED' : 'CONFIRMED'),
            'END:VEVENT', 'END:VCALENDAR',
        ];

        return response(implode("\r\n", $lines)."\r\n", 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Content-Disposition' => 'attachment; filename="inspection.ics"']);
    }

    public function feedback(string $token): Response
    {
        $attendance = $this->findAttendance($token);
        $listing = Listing::acrossAgencies()->find($attendance->listing_id);

        return Inertia::render('inspection/feedback', [
            'token' => $token,
            'address' => $listing?->displayAddress(),
            'done' => $attendance->feedback_at !== null,
            'opinions' => Feedback::OPINIONS,
            'prices' => Feedback::PRICES,
        ]);
    }

    public function feedbackStore(Request $request, string $token): RedirectResponse
    {
        $attendance = $this->findAttendance($token);
        abort_if($attendance->feedback_at !== null, 422, 'Thanks, we already have your feedback.');
        $data = $request->validate([
            'opinion' => ['required', Rule::in(array_keys(Feedback::OPINIONS))],
            'price' => ['nullable', Rule::in(array_keys(Feedback::PRICES))],
            'comments' => ['nullable', 'string', 'max:2000'],
            'wants_contract' => ['boolean'],
        ]);
        $this->inspections->feedback($attendance, [
            'opinion' => (string) $data['opinion'], 'price' => $data['price'] ?? null, 'comments' => $data['comments'] ?? null, 'wants_contract' => (bool) ($data['wants_contract'] ?? false),
        ]);

        return back()->with('status', 'Thanks, the seller will see your feedback.');
    }

    /** For a private seller to send a friend: when, where and how many are booked. */
    public function share(string $token): Response
    {
        $inspection = Inspection::query()->with('listing')->where('safety_token', $token)->firstOrFail();

        return Inertia::render('inspection/share', [
            'address' => $inspection->listing?->displayAddress(),
            'when' => InspectionTimes::label($inspection),
            'cancelled' => $inspection->cancelled_at !== null,
            'booked' => (int) $inspection->bookings()->where('status', 'booked')->sum('people'),
            'checkedIn' => InspectionAttendance::query()->where('inspection_id', $inspection->id)->count(),
        ]);
    }

    /** The vendor report link from the agent's email (signed, 30 days). */
    public function report(string $listing, InspectionReport $report): Response
    {
        $model = Listing::acrossAgencies()->where('public_id', $listing)->firstOrFail();

        return Inertia::render('inspection/report', ['report' => $report->for($model), 'generated' => InspectionReport::generatedAt()]);
    }

    /**
     * @return array{name: string, email: string|null, phone: string|null, share_with_seller: bool, marketing: bool}
     */
    public static function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:190'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:32', 'regex:/^[0-9 +()-]{8,}$/'],
            'share_with_seller' => ['boolean'],
            'marketing' => ['boolean'],
        ], ['email.required_without' => 'Enter your mobile or email.', 'phone.required_without' => 'Enter your mobile or email.']);

        return [
            'name' => (string) $data['name'], 'email' => $data['email'] ?? null, 'phone' => $data['phone'] ?? null,
            'share_with_seller' => (bool) ($data['share_with_seller'] ?? false), 'marketing' => (bool) ($data['marketing'] ?? false),
        ];
    }

    private function listing(string $token): Listing
    {
        return Listing::acrossAgencies()->where('checkin_token', $token)->firstOrFail();
    }

    private function findBooking(string $token): InspectionBooking
    {
        return InspectionBooking::query()->with('inspection.listing')->where('token', $token)->firstOrFail();
    }

    private function findAttendance(string $token): InspectionAttendance
    {
        return InspectionAttendance::query()->where('feedback_token', $token)->firstOrFail();
    }
}
