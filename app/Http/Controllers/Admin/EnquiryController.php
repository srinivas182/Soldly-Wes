<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Ai\Bot\DemoCalendar;
use App\Domain\Ai\Bot\Models\DemoBooking;
use App\Domain\Marketing\Enums\EnquiryStatus;
use App\Domain\Marketing\Enums\EnquiryType;
use App\Domain\Marketing\Models\PartnerEnquiry;
use App\Domain\Shared\Settings\Settings;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Super admin inbox for demo requests and contact-page questions.
 */
class EnquiryController extends Controller
{
    public function index(Request $request): Response
    {
        $status = EnquiryStatus::tryFrom((string) $request->query('status', ''));
        $type = EnquiryType::tryFrom((string) $request->query('type', ''));

        $enquiries = PartnerEnquiry::query()
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->when($type !== null, fn ($q) => $q->where('type', $type))
            ->latest()
            ->paginate(25)
            ->withQueryString()
            ->through(fn (PartnerEnquiry $e): array => [
                'id' => $e->id,
                'type' => $e->type->value,
                'type_label' => $e->type->label(),
                'status' => $e->status->value,
                'name' => $e->name,
                'email' => $e->email,
                'phone' => $e->phone,
                'agency_name' => $e->agency_name,
                'offices' => $e->offices,
                'state' => $e->state,
                'message' => $e->message,
                'created_at' => $e->created_at->toIso8601String(),
                // Sprint 54.1: the demo they booked with this enquiry, if any.
                'demo_at' => ($d = DemoBooking::query()->where('status', 'booked')->where(fn ($q) => $q->where('partner_enquiry_id', $e->id)->orWhere('email', $e->email))->latest('starts_at')->first()) !== null
                    ? $d->starts_at->copy()->setTimezone(DemoCalendar::TZ)->format('D j M Y, g:ia') : null,
            ]);

        return Inertia::render('admin/enquiries', [
            'enquiries' => $enquiries,
            'filters' => ['status' => $status?->value, 'type' => $type?->value],
            'counts' => [
                'new' => PartnerEnquiry::query()->where('status', EnquiryStatus::New)->count(),
            ],
            'statuses' => array_map(fn (EnquiryStatus $s): array => ['value' => $s->value, 'label' => $s->label()], EnquiryStatus::cases()),
            // Sprint 39.2: demos booked in Soldly's own calendar, and its hours.
            'demos' => DemoBooking::query()->where('status', 'booked')->where('starts_at', '>=', now()->subDay())->orderBy('starts_at')->limit(30)->get()
                ->map(fn (DemoBooking $d) => ['id' => $d->id, 'name' => $d->name, 'email' => $d->email, 'phone' => $d->phone, 'agency_name' => $d->agency_name,
                    'at' => $d->starts_at->copy()->setTimezone(DemoCalendar::TZ)->format('D j M, g:ia')])->values(),
            'demoCalendar' => app(DemoCalendar::class)->config(),
        ]);
    }

    /** Soldly's demo calendar: hours, length, notice and who is told (Sprint 39.2). */
    public function demoCalendar(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate([
            'minutes' => ['required', 'integer', 'min:15', 'max:120'], 'notice_hours' => ['required', 'integer', 'min:0', 'max:168'],
            'days_ahead' => ['required', 'integer', 'min:1', 'max:60'], 'email' => ['required', 'email', 'max:190'],
            'hours' => ['array'], 'hours.*' => ['nullable', 'array', 'size:2'], 'hours.*.*' => ['nullable', 'date_format:H:i'],
        ]);
        $hours = [];
        foreach ((array) ($data['hours'] ?? []) as $day => $range) {
            if (is_array($range) && filled($range[0] ?? null) && filled($range[1] ?? null) && $range[0] < $range[1] && in_array((string) $day, ['1', '2', '3', '4', '5', '6', '7'], true)) {
                $hours[(string) $day] = [$range[0], $range[1]];
            }
        }
        $settings->set('demo.calendar', [...array_intersect_key($data, array_flip(['minutes', 'notice_hours', 'days_ahead', 'email'])), 'hours' => $hours]);

        return back()->with('status', 'Demo calendar saved.');
    }

    public function update(Request $request, PartnerEnquiry $enquiry): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::enum(EnquiryStatus::class)]]);

        $enquiry->update(['status' => $data['status']]);

        return back()->with('status', 'enquiry-updated');
    }
}
