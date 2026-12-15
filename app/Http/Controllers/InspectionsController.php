<?php

namespace App\Http\Controllers;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Contact\Models\ContactActivity;
use App\Domain\Contact\Phone;
use App\Domain\Copilot\Transcribe\TranscribeFailed;
use App\Domain\Copilot\Transcribe\Transcriber;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inbox\InboxAccess;
use App\Domain\Inspection\AttendeeNotes;
use App\Domain\Inspection\Feedback;
use App\Domain\Inspection\InspectionAccess;
use App\Domain\Inspection\InspectionReport;
use App\Domain\Inspection\Inspections;
use App\Domain\Inspection\InspectionSlots;
use App\Domain\Inspection\InspectionTimes;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Inspection\Models\InspectionRequest;
use App\Domain\Inspection\Notifications\VendorReportShared;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Support\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Running inspections, for private sellers, agencies and agents: times, private-inspection
 * requests, the attendee register, check-in (by the host or on a locked kiosk) and changes.
 */
class InspectionsController extends Controller
{
    public function __construct(private readonly InspectionAccess $access, private readonly Inspections $inspections) {}

    public function index(Request $request): Response
    {
        $area = $this->area($request);
        $user = $this->authUser($request);
        $listings = $this->access->listings($user, $area, 'inspections')->whereIn('status', [ListingStatus::Active->value, ListingStatus::UnderOffer->value, ListingStatus::PendingApproval->value, ListingStatus::Draft->value])->orderBy('id')->get();
        $ids = $this->access->listings($user, $area, 'inspections')->pluck('id');
        $inspections = Inspection::query()->with('listing')->whereIn('listing_id', $ids)->whereNull('cancelled_at')
            ->where('ends_at', '>=', now()->subDays(14))->orderBy('starts_at')->limit(100)->get();
        $counts = InspectionBooking::query()->whereIn('inspection_id', $inspections->pluck('id'))->whereIn('status', ['booked', 'attended', 'no_show'])
            ->selectRaw('inspection_id, sum(people) as total')->groupBy('inspection_id')->pluck('total', 'inspection_id');
        $attended = InspectionAttendance::query()->whereIn('inspection_id', $inspections->pluck('id'))->selectRaw('inspection_id, count(*) as total')->groupBy('inspection_id')->pluck('total', 'inspection_id');

        // Agents also see the agency's opens today and ones they host, to get their own sign-in QR (Sprint 45.2).
        $slots = app(InspectionSlots::class);
        $helping = $area === 'agent' ? $this->access->helping($user)->whereNotIn('listing_id', $ids)->orderBy('starts_at')->limit(20)->get() : collect();

        return Inertia::render('inspections/index', [
            'area' => $area,
            'helping' => $helping->map(fn (Inspection $i) => ['id' => $i->id, 'label' => InspectionTimes::label($i), 'address' => $i->listing?->displayAddress()])->values(),
            'listings' => $listings->map(fn (Listing $l) => ['id' => $l->public_id, 'address' => $l->displayAddress(),
                // Sprint 47.1: who manages the times on agency listings.
                'seller_manages' => $l->agency_id !== null ? $slots->sellerManages($l) : null])->values(),
            'sellerDefault' => $area === 'agency' ? (bool) (app(CurrentAgency::class)->get()->seller_manages_inspections ?? true) : null,
            'slotLengths' => InspectionSlots::LENGTHS,
            'slotGaps' => InspectionSlots::GAPS,
            'inspections' => $inspections->map(fn (Inspection $i) => [
                'id' => $i->id,
                'label' => InspectionTimes::label($i),
                'address' => $i->listing?->displayAddress(),
                'type' => $i->type->value,
                'past' => $i->ends_at->isPast(),
                'booked' => (int) ($counts[$i->id] ?? 0),
                'attended' => (int) ($attended[$i->id] ?? 0),
                'capacity' => $i->capacity,
                'bookable' => $i->bookable,
                'window' => $i->window_key,
                'by_seller' => $i->added_by_seller,
            ])->values(),
            'requests' => InspectionRequest::query()->with(['contact', 'listing'])->whereIn('listing_id', $ids)->where('status', 'requested')->latest('id')->get()
                ->map(fn (InspectionRequest $r) => [
                    'id' => $r->id, 'name' => $r->contact?->displayName(), 'mobile' => Phone::display($r->contact?->mobile), 'verified' => $r->mobile_verified_at !== null,
                    'address' => $r->listing?->displayAddress(), 'preferred_times' => $r->preferred_times, 'at' => $r->created_at->toIso8601String(),
                ])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $area = $this->area($request);
        $user = $this->authUser($request);
        $data = $request->validate([
            'listing' => ['required', 'string'],
            'date' => ['required', 'date_format:Y-m-d'],
            'start' => ['required', 'date_format:H:i'],
            'end' => ['required', 'date_format:H:i'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'registration_required' => ['boolean'],
            // Sprint 47.1: private times offered as bookable slots.
            'kind' => ['nullable', Rule::in(['open_home', 'private_slots'])],
            'minutes' => ['nullable', 'integer', Rule::in(InspectionSlots::LENGTHS)],
            'gap' => ['nullable', 'integer', Rule::in(InspectionSlots::GAPS)],
        ]);
        $listing = $this->access->listings($user, $area, 'inspections')->where('public_id', $data['listing'])->firstOrFail();
        [$starts, $ends] = $this->times($listing, (string) $data['date'], (string) $data['start'], (string) $data['end']);
        if (($data['kind'] ?? 'open_home') === 'private_slots') {
            $made = app(InspectionSlots::class)->offer($listing, $starts, $ends, (int) ($data['minutes'] ?? 30), (int) ($data['gap'] ?? 0), $user);

            return back()->with('status', count($made).' private times added. Buyers can book one each on the listing page.');
        }
        $this->inspections->schedule($listing, ['starts_at' => $starts, 'ends_at' => $ends, 'capacity' => $data['capacity'] ?? null, 'registration_required' => (bool) ($data['registration_required'] ?? false)], $user);

        return back()->with('status', 'Open home added. It shows on the listing page and goes to the portals.');
    }

    /** Take the free private times of a window off the listing (Sprint 47.1). */
    public function withdrawWindow(Request $request, string $window): RedirectResponse
    {
        $user = $this->authUser($request);
        $ids = $this->access->listings($user, $this->area($request), 'inspections')->pluck('id');
        $slot = Inspection::query()->whereIn('listing_id', $ids)->where('window_key', $window)->firstOrFail();
        $listing = $slot->listing;
        abort_if($listing === null, 404);
        $n = app(InspectionSlots::class)->withdraw($listing, $window, $user);

        return back()->with('status', $n === 0 ? 'Every time in that window is booked, so nothing was removed.' : "{$n} free times removed. Booked times stay.");
    }

    /** Whether the seller of an agency listing may manage its inspection times (Sprint 47.1). */
    public function sellerTimes(Request $request, string $listing): RedirectResponse
    {
        $user = $this->authUser($request);
        $model = $this->access->listings($user, $this->area($request), 'inspections')->where('public_id', $listing)->whereNotNull('agency_id')->firstOrFail();
        $data = $request->validate(['seller_manages' => ['required', 'boolean']]);
        $model->forceFill(['seller_manages_inspections' => (bool) $data['seller_manages']])->save();
        app(AuditLogger::class)->log('listing.seller_times', $model, [], ['seller_manages' => (bool) $data['seller_manages']], $user);

        return back()->with('status', $data['seller_manages'] ? 'The seller can now add and change inspection times from their page.' : 'Only your team can change inspection times now.');
    }

    /** The agency's default for new listings (Sprint 47.1). Principals and admins only. */
    public function sellerTimesDefault(Request $request): RedirectResponse
    {
        $user = $this->authUser($request);
        $current = app(CurrentAgency::class);
        $agency = $current->get();
        abort_unless($agency !== null && in_array($current->role(), [AgencyRole::Principal, AgencyRole::Admin], true), 403);
        $data = $request->validate(['seller_manages' => ['required', 'boolean']]);
        $agency->forceFill(['seller_manages_inspections' => (bool) $data['seller_manages']])->save();
        app(AuditLogger::class)->log('agency.seller_times_default', $agency, [], ['seller_manages' => (bool) $data['seller_manages']], $user);

        return back()->with('status', 'Saved. Listings you haven’t set yourself follow this.');
    }

    public function show(Request $request, int $inspection): Response
    {
        $area = $this->area($request);
        $model = $this->access->inspection($this->authUser($request), $area, $inspection, helping: true);
        $listing = $model->listing;
        abort_if($listing === null, 404);
        $private = $listing->seller_id !== null;
        $visits = InspectionAttendance::query()->where('listing_id', $listing->id)->selectRaw('contact_id, count(*) as visits')->groupBy('contact_id')->pluck('visits', 'contact_id');
        $attendances = InspectionAttendance::query()->with(['contact', 'registrar:id,name'])->where('inspection_id', $model->id)->orderBy('checked_in_at')->get();
        $scores = Enquiry::acrossAgencies()->whereIn('id', $attendances->pluck('enquiry_id')->filter()->all())->get(['id', 'score', 'score_band', 'score_reasons'])->keyBy('id'); // Sprint 47.3
        $n = 0;

        return Inertia::render('inspections/show', [
            'area' => $area,
            'inspection' => [
                'id' => $model->id, 'listing' => $listing->public_id, 'label' => InspectionTimes::label($model), 'address' => $listing->displayAddress(), 'type' => $model->type->value,
                'cancelled' => $model->cancelled_at !== null, 'past' => $model->ends_at->isPast(), 'capacity' => $model->capacity, 'running_late' => $model->running_late_minutes,
                'date' => InspectionTimes::local($model->starts_at, $listing)->format('Y-m-d'),
                'start' => InspectionTimes::local($model->starts_at, $listing)->format('H:i'),
                'end' => InspectionTimes::local($model->ends_at, $listing)->format('H:i'),
            ],
            // Each agent's own sign-in link, so people they sign in are credited to them (Sprint 45.2).
            'checkinUrl' => url('/check-in/'.$this->inspections->ensureCheckinToken($listing)).($listing->agency_id !== null ? '?a='.Inspections::agentCode($listing, $this->authUser($request)->id) : ''),
            'shareUrl' => $model->safety_token !== null ? url('/inspection-share/'.$model->safety_token) : null,
            'bookings' => $model->bookings()->with('contact')->orderBy('created_at')->get()->map(fn (InspectionBooking $b) => [
                'id' => $b->id, 'name' => $b->contact?->displayName(), 'mobile' => Phone::display($b->contact?->mobile), 'email' => $b->contact?->email, 'people' => $b->people, 'status' => $b->status,
                'conversation' => $b->conversation_id,
            ])->values(),
            'attendees' => $attendances->map(function (InspectionAttendance $a) use ($private, $visits, $scores, &$n) {
                $n++;
                $shown = ! $private || $a->share_with_seller;

                return [
                    'id' => $a->id,
                    'name' => $shown ? $a->contact?->displayName() : "Buyer {$n}",
                    'contact' => $shown ? implode(' · ', array_filter([Phone::display($a->contact?->mobile), $a->contact?->email])) : 'Kept private; reply through '.Brand::name(),
                    'visits' => (int) ($visits[$a->contact_id] ?? 1),
                    'interest' => $a->interest,
                    'tags' => $a->tags ?? [], // Sprint 45.3
                    'notes' => $a->notes,
                    'method' => $a->method,
                    'agent' => $a->registrar?->name, // who signed them in (Sprint 45.2)
                    // Likelihood score with its reasons (Sprint 47.3); not for private sellers' hidden buyers.
                    'score' => $shown && $a->enquiry_id !== null ? $scores->get($a->enquiry_id)?->only(['score', 'score_band', 'score_reasons']) : null,
                    'feedback' => $a->feedback !== null ? array_filter([
                        Feedback::OPINIONS[$a->feedback['opinion'] ?? ''] ?? null,
                        isset($a->feedback['price']) ? Feedback::PRICES[$a->feedback['price']] ?? null : null,
                        ($a->feedback['wants_contract'] ?? false) ? 'Wants the contract' : null,
                        $a->feedback['comments'] ?? null,
                    ]) : [],
                    'at' => $a->checked_in_at->toIso8601String(),
                ];
            })->values(),
            'interest' => InspectionAttendance::INTEREST,
            'tagOptions' => AttendeeNotes::TAGS, // Sprint 45.3
            'voice' => app(Transcriber::class)->available(),
        ]);
    }

    public function update(Request $request, int $inspection): RedirectResponse
    {
        $area = $this->area($request);
        $user = $this->authUser($request);
        $model = $this->access->inspection($user, $area, $inspection);
        $data = $request->validate([
            'action' => ['required', Rule::in(['move', 'cancel', 'late'])],
            'date' => ['required_if:action,move', 'nullable', 'date_format:Y-m-d'],
            'start' => ['required_if:action,move', 'nullable', 'date_format:H:i'],
            'end' => ['required_if:action,move', 'nullable', 'date_format:H:i'],
            'minutes' => ['required_if:action,late', 'nullable', 'integer', 'min:5', 'max:120'],
        ]);
        match ($data['action']) {
            'cancel' => $this->inspections->cancel($model, $user),
            'late' => $this->inspections->runningLate($model, (int) $data['minutes'], $user),
            default => $this->inspections->move($model, ...[...$this->times($model->listing ?? new Listing, (string) $data['date'], (string) $data['start'], (string) $data['end']), $user]),
        };

        return back()->with('status', match ($data['action']) {
            'cancel' => 'Cancelled. Everyone booked has been told.',
            'late' => 'Everyone booked has been told you are running late.',
            default => 'New time saved. Everyone booked has been told.',
        });
    }

    /** The host checks someone in, or the kiosk does. */
    public function checkIn(Request $request, int $inspection): RedirectResponse
    {
        $area = $this->area($request);
        $model = $this->access->inspection($this->authUser($request), $area, $inspection, helping: true);
        $kiosk = $request->session()->get('kiosk') === $model->id;
        $this->inspections->checkIn($model, InspectionPublicController::validated($request), $kiosk ? 'kiosk' : 'host', $this->authUser($request)->id); // the agent at the open (Sprint 45.2)

        return back()->with('status', $kiosk ? 'Thanks, you are checked in. Enjoy the inspection.' : 'Checked in.');
    }

    public function attendance(Request $request, int $attendance): RedirectResponse
    {
        $area = $this->area($request);
        $user = $this->authUser($request);
        $model = InspectionAttendance::query()->where(fn ($q) => $q->whereIn('listing_id', $this->access->listings($user, $area, 'inspections')->select('id'))
            ->orWhere('registered_by', $user->id))->findOrFail($attendance); // agents can note people they signed in (Sprint 45.2)
        $data = $request->validate([
            'interest' => ['nullable', Rule::in(array_keys(InspectionAttendance::INTEREST))], 'notes' => ['nullable', 'string', 'max:2000'],
            'tags' => ['sometimes', 'array', 'max:10'], 'tags.*' => [Rule::in(array_keys(AttendeeNotes::TAGS))], // Sprint 45.3
        ]);
        $model->forceFill($data)->save();
        app(AttendeeNotes::class)->sync($model);

        return back();
    }

    /** A voice note about an attendee (Sprint 45.3): up to 60 seconds, typed out in Sydney, the audio then deleted. */
    public function attendanceVoice(Request $request, int $attendance, Transcriber $transcriber): JsonResponse
    {
        $model = $this->attendeeFor($request, $attendance);
        $request->validate(['audio' => ['required', 'file', 'max:5120', 'mimetypes:audio/webm,audio/ogg,audio/mp4,audio/mpeg,audio/wav,audio/x-wav,audio/x-m4a,video/webm']]);
        if (! $transcriber->available()) {
            throw ValidationException::withMessages(['audio' => 'Voice notes aren’t switched on yet. Type the note instead.']);
        }
        $file = $request->file('audio');
        abort_unless($file instanceof UploadedFile, 422);
        try {
            $job = $transcriber->start((string) $file->get(), (string) $file->getMimeType(), 'attendee-'.$model->id.'-'.Str::lower((string) Str::ulid()));
        } catch (TranscribeFailed) {
            throw ValidationException::withMessages(['audio' => 'We couldn’t start typing that out. Please try again.']);
        }
        Cache::put('attendee-voice:'.$job, ['attendance' => $model->id, 'user' => $this->authUser($request)->id], now()->addHour());

        return response()->json(['job' => $job]);
    }

    public function attendanceVoiceResult(Request $request, int $attendance, string $job, Transcriber $transcriber, AttendeeNotes $notes): JsonResponse
    {
        $model = $this->attendeeFor($request, $attendance);
        $user = $this->authUser($request);
        $owner = Cache::get('attendee-voice:'.$job);
        abort_unless(is_array($owner) && $owner['attendance'] === $model->id && $owner['user'] === $user->id, 404);
        try {
            $text = $transcriber->result($job);
        } catch (TranscribeFailed) {
            Cache::forget('attendee-voice:'.$job);

            return response()->json(['status' => 'failed', 'message' => 'We couldn’t make out the recording. Please type the note instead.']);
        }
        if ($text === null) {
            return response()->json(['status' => 'working']);
        }
        Cache::forget('attendee-voice:'.$job);
        $notes->addNote($model, $text, Str::before($user->name, ' '));

        return response()->json(['status' => 'done', 'text' => $text, 'notes' => $model->refresh()->notes, 'suggest' => $notes->suggest($text)]);
    }

    private function attendeeFor(Request $request, int $attendance): InspectionAttendance
    {
        $user = $this->authUser($request);
        $area = $this->area($request);

        return InspectionAttendance::query()->where(fn ($q) => $q->whereIn('listing_id', $this->access->listings($user, $area, 'inspections')->select('id'))
            ->orWhere('registered_by', $user->id))->findOrFail($attendance);
    }

    public function booking(Request $request, int $booking): RedirectResponse
    {
        $area = $this->area($request);
        $model = InspectionBooking::query()->whereHas('inspection', fn ($q) => $q->whereIn('listing_id', $this->access->listings($this->authUser($request), $area, 'inspections')->select('id')))->findOrFail($booking);
        $status = (string) $request->validate(['status' => ['required', Rule::in(['booked', 'attended', 'no_show', 'cancelled'])]])['status'];
        $this->inspections->markBooking($model, $status);

        return back();
    }

    public function acceptRequest(Request $request, int $inspectionRequest): RedirectResponse
    {
        $area = $this->area($request);
        $user = $this->authUser($request);
        $model = InspectionRequest::query()->whereIn('listing_id', $this->access->listings($user, $area, 'inspections')->select('id'))->findOrFail($inspectionRequest);
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'start' => ['required', 'date_format:H:i'], 'end' => ['required', 'date_format:H:i']]);
        $this->inspections->acceptRequest($model, ...[...$this->times($model->listing ?? new Listing, (string) $data['date'], (string) $data['start'], (string) $data['end']), $user]);

        return back()->with('status', 'Booked. The buyer has been sent the time.');
    }

    public function declineRequest(Request $request, int $inspectionRequest): RedirectResponse
    {
        $area = $this->area($request);
        $user = $this->authUser($request);
        $model = InspectionRequest::query()->whereIn('listing_id', $this->access->listings($user, $area, 'inspections')->select('id'))->findOrFail($inspectionRequest);
        $this->inspections->declineRequest($model, $user, (string) ($request->validate(['message' => ['nullable', 'string', 'max:2000']])['message'] ?? ''));

        return back()->with('status', 'Request declined.');
    }

    /** The vendor report for one listing, and sharing it with the vendor. */
    public function report(Request $request, string $listing, InspectionReport $report): Response
    {
        $area = $this->area($request);
        $model = $this->access->listings($this->authUser($request), $area, 'inspections')->where('public_id', $listing)->firstOrFail();

        return Inertia::render('inspections/report', [
            'area' => $area,
            'listing' => $model->public_id,
            'report' => $report->for($model),
            'canShare' => $area !== 'seller',
            // History from the agency's old system (Sprint 34.3): the agency's own records, never shown to the seller.
            'pastInterest' => $area === 'seller' ? [] : ContactActivity::query()->with('contact')->where('agency_id', $model->agency_id)
                ->where('listing_id', $model->id)->whereIn('kind', array_keys(ContactActivity::HISTORY_KINDS))->orderByDesc('happened_at')->limit(200)->get()
                ->map(fn (ContactActivity $a) => ['kind' => $a->kind, 'date' => $a->happened_at->toIso8601String(), 'who' => $a->contact?->displayName() ?? 'Someone', 'contact_id' => $a->contact_id, 'body' => $a->body])->values(),
        ]);
    }

    public function shareReport(Request $request, string $listing): RedirectResponse
    {
        $area = $this->area($request);
        abort_if($area === 'seller', 404);
        $model = $this->access->listings($this->authUser($request), $area, 'inspections')->where('public_id', $listing)->firstOrFail();
        $email = (string) $request->validate(['email' => ['required', 'email', 'max:190']])['email'];
        $url = URL::temporarySignedRoute('inspections.report.public', now()->addDays(30), ['listing' => $model->public_id]);
        Notification::route('mail', $email)->notify(new VendorReportShared($model->displayAddress(), $url, $this->authUser($request)->name));

        return back()->with('status', "Report sent to {$email}.");
    }

    /** Kiosk mode: the host's phone or tablet becomes a check-in screen, locked with a PIN. */
    public function kiosk(Request $request, int $inspection): Response|RedirectResponse
    {
        $area = $this->area($request);
        $model = $this->access->inspection($this->authUser($request), $area, $inspection);
        if ($request->isMethod('post')) {
            $pin = (string) $request->validate(['pin' => ['required', 'digits:4']])['pin'];
            $request->session()->put(['kiosk' => $model->id, 'kiosk_pin' => hash_hmac('sha256', $pin, (string) config('app.key'))]);

            return redirect("/{$area}/inspections/{$model->id}/kiosk");
        }
        abort_unless($request->session()->get('kiosk') === $model->id, 403);
        $listing = $model->listing;

        return Inertia::render('inspection/check-in', [
            'token' => null,
            'postUrl' => "/{$area}/inspections/{$model->id}/check-in",
            'exitUrl' => "/{$area}/inspections/{$model->id}/kiosk/exit",
            'address' => $listing?->displayAddress(),
            'inspection' => InspectionTimes::label($model),
            'privateSeller' => $listing?->seller_id !== null,
            'kiosk' => true,
        ]);
    }

    public function exitKiosk(Request $request, int $inspection): RedirectResponse
    {
        $area = $this->area($request);
        $pin = (string) $request->validate(['pin' => ['required', 'digits:4']])['pin'];
        if (! hash_equals((string) $request->session()->get('kiosk_pin'), hash_hmac('sha256', $pin, (string) config('app.key')))) {
            return back()->withErrors(['pin' => 'That PIN is not right.']);
        }
        $request->session()->forget(['kiosk', 'kiosk_pin']);

        return redirect("/{$area}/inspections/{$inspection}");
    }

    /**
     * Local date and times on the property's own clock, as UTC.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function times(Listing $listing, string $date, string $start, string $end): array
    {
        $zone = InspectionTimes::zone($listing);

        return [Carbon::parse("{$date} {$start}", $zone)->utc(), Carbon::parse("{$date} {$end}", $zone)->utc()];
    }

    private function area(Request $request): string
    {
        $area = (string) $request->route('area');
        abort_unless(in_array($area, InboxAccess::AREAS, true), 404);

        return $area;
    }
}
