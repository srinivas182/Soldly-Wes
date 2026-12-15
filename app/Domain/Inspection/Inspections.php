<?php

namespace App\Domain\Inspection;

use App\Domain\Agent\Calendar\CalendarSync;
use App\Domain\Contact\Contacts;
use App\Domain\Contact\Models\Contact;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Enums\EnquiryStatus;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inbox\Inbox;
use App\Domain\Inbox\InboxAccess;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Inspection\Models\InspectionRequest;
use App\Domain\Inspection\Notifications\AttendeeThanks;
use App\Domain\Inspection\Notifications\BookingConfirmed;
use App\Domain\Inspection\Notifications\HostSummary;
use App\Domain\Inspection\Notifications\InspectionUpdate;
use App\Domain\Leads\BuyerScores;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Outbox\Outbox;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Open homes and private inspections: scheduling, online booking with reminders, changes sent to
 * everyone booked, QR and kiosk check-in, same-day follow-up and buyer feedback.
 */
class Inspections
{
    /** Check-in works from an hour before an inspection starts until an hour after it ends. */
    public const CHECKIN_WINDOW_MINUTES = 60;

    public function __construct(
        private readonly Contacts $contacts,
        private readonly Inbox $inbox,
        private readonly BuyerMessages $messages,
        private readonly AuditLogger $audit,
        private readonly PublicListings $public,
        private readonly Outbox $outbox,
    ) {}

    /**
     * @param  array{starts_at: Carbon, ends_at: Carbon, type?: InspectionType, capacity?: int|null, registration_required?: bool, notes?: string|null}  $data
     */
    public function schedule(Listing $listing, array $data, User $by, bool $bySeller = false): Inspection
    {
        if ($data['starts_at']->isPast()) {
            throw ValidationException::withMessages(['starts_at' => 'Choose a time in the future.']);
        }
        if ($data['ends_at']->lte($data['starts_at'])) {
            throw ValidationException::withMessages(['ends_at' => 'The inspection must end after it starts.']);
        }
        CalendarSync::ensureFree($by->id, $data['starts_at'], $data['ends_at']); // the agent's own calendar (Sprint 14.4)
        $this->ensureCheckinToken($listing);
        $inspection = Inspection::query()->create([
            'listing_id' => $listing->id,
            'type' => $data['type'] ?? InspectionType::OpenHome,
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'],
            'capacity' => $data['capacity'] ?? null,
            'registration_required' => $data['registration_required'] ?? false,
            'host_user_id' => $by->id,
            'notes' => $data['notes'] ?? null,
            'safety_token' => $listing->seller_id !== null ? Str::random(40) : null,
            'added_by_seller' => $bySeller && $listing->agency_id !== null, // the vendor of an agency listing (Sprint 47.1)
        ]);
        $this->audit->log('inspection.scheduled', $listing, [], ['inspection' => $inspection->id, 'by_seller' => $bySeller], $by);
        $this->changed($inspection, 'scheduled');

        return $inspection;
    }

    /** New times: everyone booked is told. */
    public function move(Inspection $inspection, Carbon $startsAt, Carbon $endsAt, User $by): void
    {
        if ($endsAt->lte($startsAt) || $startsAt->isPast()) {
            throw ValidationException::withMessages(['starts_at' => 'Choose a future time that ends after it starts.']);
        }
        CalendarSync::ensureFree($by->id, $startsAt, $endsAt);
        $inspection->forceFill(['starts_at' => $startsAt, 'ends_at' => $endsAt, 'running_late_minutes' => null])->save();
        InspectionBooking::query()->where('inspection_id', $inspection->id)->where('status', 'booked')->update(['reminded_day_at' => null, 'reminded_soon_at' => null]);
        $this->tellBooked($inspection, 'moved');
        $this->changed($inspection, 'moved');
        $this->audit->log('inspection.moved', $inspection, [], [], $by);
    }

    public function cancel(Inspection $inspection, User $by): void
    {
        $inspection->forceFill(['cancelled_at' => now()])->save();
        $this->tellBooked($inspection, 'cancelled');
        InspectionBooking::query()->where('inspection_id', $inspection->id)->where('status', 'booked')->update(['status' => 'cancelled', 'updated_at' => now()]);
        $this->changed($inspection, 'cancelled');
        $this->audit->log('inspection.cancelled', $inspection, [], [], $by);
    }

    public function runningLate(Inspection $inspection, int $minutes, User $by): void
    {
        $inspection->forceFill(['running_late_minutes' => $minutes])->save();
        $this->tellBooked($inspection, 'late', $minutes);
        $this->changed($inspection, 'running_late', ['minutes' => $minutes]);
    }

    /**
     * A buyer books a place.
     *
     * @param  array{name: string, email?: string|null, phone?: string|null, people?: int}  $data
     */
    public function book(Inspection $inspection, array $data, string $source = 'web', ?Contact $contact = null): InspectionBooking
    {
        $listing = $inspection->listing;
        if ($listing === null || $inspection->cancelled_at !== null || $inspection->ends_at->isPast()) {
            throw ValidationException::withMessages(['inspection' => 'That inspection is no longer open for booking.']);
        }
        $people = max(1, min(6, (int) ($data['people'] ?? 1)));
        if ($inspection->bookable && $inspection->placesLeft() === 0) {
            throw ValidationException::withMessages(['inspection' => 'That time has just been taken. Please choose another.']);
        }
        $left = $inspection->bookable ? null : $inspection->placesLeft();
        if ($left !== null && $left < $people) {
            throw ValidationException::withMessages(['inspection' => $left === 0 ? 'That inspection is full. Ask for a private inspection instead.' : "Only {$left} places are left."]);
        }
        $owner = Inbox::ownerFor($listing);
        $contact ??= $this->contacts->match($owner, $data['name'], $data['email'] ?? null, $data['phone'] ?? null, 'booking');
        $conversation = $this->inbox->conversationFor($owner, $contact, $listing, 'inspection_booking');

        $booking = InspectionBooking::query()->where('inspection_id', $inspection->id)->where('contact_id', $contact->id)->first();
        if ($booking !== null && $booking->status === 'booked') {
            return $booking;
        }
        $booking = DB::transaction(function () use ($booking, $inspection, $contact, $conversation, $source, $people, $listing): InspectionBooking {
            if ($inspection->bookable) {
                // A private slot: lock it so two buyers can't take the same time (Sprint 47.1).
                if (Inspection::query()->whereKey($inspection->id)->lockForUpdate()->first()?->placesLeft() === 0) {
                    throw ValidationException::withMessages(['inspection' => 'That time has just been taken. Please choose another.']);
                }
            }
            $booking ??= new InspectionBooking(['inspection_id' => $inspection->id, 'contact_id' => $contact->id, 'token' => Str::random(40)]);
            $booking->fill(['conversation_id' => $conversation->id, 'status' => 'booked', 'source' => $source, 'people' => $people, 'reminded_day_at' => null, 'reminded_soon_at' => null])->save();
            $this->outbox->record('inspection', $inspection->id, 'inspection.booked', ['listing_id' => $listing->id, 'booking_id' => $booking->id, 'source' => $source, 'people' => $people], $listing->agency_id);

            return $booking;
        });
        // Every booking is a lead on the listing, credited to the agent hosting it (Sprint 47.2).
        $this->inspectionEnquiry($listing, $contact, $inspection, 'booked', $listing->agency_id !== null ? $inspection->host_user_id : null);
        $when = InspectionTimes::label($inspection);
        $conversation->messages()->create(['direction' => 'in', 'channel' => 'web', 'sender_kind' => 'system', 'status' => 'received',
            'body' => "Booked into the inspection on {$when}".($people > 1 ? " ({$people} people)" : '').'.']);
        $conversation->forceFill(['last_message_at' => now()])->save();

        $this->messages->email($contact, new BookingConfirmed($booking));
        $this->messages->text($contact, $conversation, "You're booked to inspect ".InspectionTimes::where($listing).", {$when}. Cancel: ".url('/inspection-bookings/'.$booking->token), urgent: true);

        return $booking;
    }

    public function cancelBooking(InspectionBooking $booking): void
    {
        $booking->forceFill(['status' => 'cancelled'])->save();
        $inspection = $booking->inspection;
        if ($inspection !== null) {
            $this->outbox->record('inspection', $inspection->id, 'inspection.booking_cancelled', ['listing_id' => $inspection->listing_id, 'booking_id' => $booking->id], $inspection->listing?->agency_id);
        }
        $conversation = $booking->conversation_id !== null ? Conversation::query()->find($booking->conversation_id) : null;
        if ($conversation !== null && $booking->inspection !== null) {
            $conversation->messages()->create(['direction' => 'in', 'channel' => 'web', 'sender_kind' => 'system', 'status' => 'received',
                'body' => 'Cancelled their booking for '.InspectionTimes::label($booking->inspection).'.']);
        }
    }

    /**
     * A buyer asks for a private inspection (their mobile already verified).
     *
     * @param  array{name: string, email?: string|null, phone: string, preferred_times: string}  $data
     */
    public function requestPrivate(Listing $listing, array $data): InspectionRequest
    {
        $owner = Inbox::ownerFor($listing);
        $contact = $this->contacts->match($owner, $data['name'], $data['email'] ?? null, $data['phone'], 'inspection request');
        $conversation = $this->inbox->conversationFor($owner, $contact, $listing, 'inspection_request', notifyLead: false); // the message email tells the agent
        $request = InspectionRequest::query()->create([
            'listing_id' => $listing->id, 'contact_id' => $contact->id, 'conversation_id' => $conversation->id,
            'preferred_times' => mb_substr($data['preferred_times'], 0, 500), 'mobile_verified_at' => now(),
        ]);
        $this->inbox->receive($conversation, "Asked for a private inspection. Times that suit: {$request->preferred_times}", 'web', 'contact', ['source' => 'Private inspection request']);
        $this->inspectionEnquiry($listing, $contact, null, 'requested', null); // Sprint 47.2

        return $request;
    }

    /** The seller or agent offers a time: it is booked and the buyer told. */
    public function acceptRequest(InspectionRequest $request, Carbon $startsAt, Carbon $endsAt, User $by): InspectionBooking
    {
        $listing = $request->listing;
        $contact = $request->contact;
        if ($listing === null || $contact === null || $request->status !== 'requested') {
            throw ValidationException::withMessages(['request' => 'This request has already been answered.']);
        }
        $inspection = $this->schedule($listing, ['starts_at' => $startsAt, 'ends_at' => $endsAt, 'type' => InspectionType::Private, 'capacity' => null], $by);
        $booking = $this->book($inspection, ['name' => $contact->displayName()], 'request', $contact);
        $request->forceFill(['status' => 'booked', 'inspection_id' => $inspection->id])->save();

        return $booking;
    }

    public function declineRequest(InspectionRequest $request, User $by, string $message): void
    {
        $request->forceFill(['status' => 'declined'])->save();
        $conversation = $request->conversation_id !== null ? Conversation::query()->find($request->conversation_id) : null;
        if ($conversation !== null && trim($message) !== '') {
            $this->inbox->reply($conversation, $by, $message, $conversation->contact?->email !== null ? 'email' : $conversation->last_channel);
        }
    }

    /** The inspection that check-in at this moment belongs to, if any. */
    public function current(Listing $listing, ?Carbon $at = null): ?Inspection
    {
        $at ??= now();

        return Inspection::query()->where('listing_id', $listing->id)->whereNull('cancelled_at')
            ->where('starts_at', '<=', $at->copy()->addMinutes(self::CHECKIN_WINDOW_MINUTES))
            ->where('ends_at', '>=', $at->copy()->subMinutes(self::CHECKIN_WINDOW_MINUTES))
            ->get()->sortBy(fn (Inspection $i) => abs($i->starts_at->getTimestamp() - $at->getTimestamp()))->first();
    }

    /**
     * Someone checks in (QR code on their phone, the host's kiosk, or the host typing it in).
     *
     * Every attendee becomes an enquiry on the listing, credited to the agent who signed them in (Sprint 45.2).
     *
     * @param  array{name: string, email?: string|null, phone?: string|null, share_with_seller?: bool, marketing?: bool}  $data
     */
    public function checkIn(Inspection $inspection, array $data, string $method, ?int $registeredBy = null): InspectionAttendance
    {
        $listing = $inspection->listing;
        if ($listing === null) {
            throw ValidationException::withMessages(['inspection' => 'This inspection is not available.']);
        }
        if (($data['email'] ?? null) === null && ($data['phone'] ?? null) === null) {
            throw ValidationException::withMessages(['phone' => 'Enter your mobile or email so the seller can follow up.']);
        }
        $owner = Inbox::ownerFor($listing);
        $contact = $this->contacts->match($owner, $data['name'], $data['email'] ?? null, $data['phone'] ?? null, 'open home');
        if ($data['marketing'] ?? false) {
            $this->contacts->giveConsent($contact, 'open home check-in', null, (string) config('consent.marketing.version'));
        }
        $booking = InspectionBooking::query()->where('inspection_id', $inspection->id)->where('contact_id', $contact->id)->whereIn('status', ['booked', 'no_show'])->first();
        $booking?->forceFill(['status' => 'attended'])->save();

        $attendance = InspectionAttendance::query()->firstOrCreate(
            ['inspection_id' => $inspection->id, 'contact_id' => $contact->id],
            [
                'listing_id' => $listing->id, 'booking_id' => $booking?->id, 'method' => $method,
                'share_with_seller' => $listing->seller_id === null || ($data['share_with_seller'] ?? false),
                'feedback_token' => Str::random(40), 'checked_in_at' => now(), 'registered_by' => $registeredBy,
            ],
        );
        if ($attendance->registered_by === null && $registeredBy !== null) {
            $attendance->forceFill(['registered_by' => $registeredBy])->save();
        }
        $this->attendeeEnquiry($attendance, $inspection, $listing, $contact);
        if ($attendance->wasRecentlyCreated) {
            $this->outbox->record('inspection', $inspection->id, 'inspection.checked_in', ['listing_id' => $listing->id, 'attendance_id' => $attendance->id, 'method' => $method], $listing->agency_id);
        }

        return $attendance;
    }

    /**
     * The attendee's enquiry on the listing (Sprint 45.2): "Open inspection attendee" or "Private inspection attendee",
     * one per person per listing (a repeat visit updates it), credited to the agent who met them. They were met in
     * person, so it doesn't wait in "not replied".
     */
    private function attendeeEnquiry(InspectionAttendance $attendance, Inspection $inspection, Listing $listing, Contact $contact): void
    {
        $enquiry = $this->inspectionEnquiry($listing, $contact, $inspection, 'attended', $attendance->registered_by, $attendance->checked_in_at,
            $attendance->enquiry_id !== null ? Enquiry::query()->find($attendance->enquiry_id) : null);
        if ($attendance->enquiry_id !== $enquiry->id) {
            $attendance->forceFill(['enquiry_id' => $enquiry->id])->save();
        }
    }

    /**
     * One inspection enquiry per buyer per listing (Sprint 45.2, extended in 47.2): made when they book
     * an open home or private time, ask for a private inspection, or check in, and moved on as they go
     * (requested → booked → attended). The agent who registered or hosts them is kept, never removed.
     */
    public function inspectionEnquiry(Listing $listing, Contact $contact, ?Inspection $inspection, string $stage, ?int $agent, ?Carbon $at = null, ?Enquiry $known = null): Enquiry
    {
        $at ??= now();
        $registeredBy = $stage === 'attended' ? $agent : null; // who signed them in, if anyone (Sprint 45.2)
        $private = $inspection === null || $inspection->type === InspectionType::Private;
        $source = $private ? EnquirySource::PrivateInspection : EnquirySource::OpenInspection;
        $agent ??= $listing->lead_agent_id;
        $when = $inspection !== null ? ' ('.InspectionTimes::label($inspection).')' : '';
        $message = match ($stage) {
            'requested' => 'Asked for a private inspection.',
            'booked' => ($private ? 'Booked a private inspection' : 'Booked a place at an open home').$when.'.',
            default => ($private ? 'Came to a private inspection' : 'Came to an open home').$when.'.',
        };
        $enquiry = $known ?? Enquiry::query()->where('listing_id', $listing->id)->whereIn('source', [EnquirySource::OpenInspection->value, EnquirySource::PrivateInspection->value])
            ->whereJsonContains('meta->contact_id', $contact->id)->first();
        $visits = InspectionAttendance::query()->where('listing_id', $listing->id)->where('contact_id', $contact->id)->count();
        $order = ['requested' => 1, 'booked' => 2, 'attended' => 3];
        if ($enquiry === null) {
            $created = Enquiry::query()->create([
                'listing_id' => $listing->id, 'agency_id' => $listing->agency_id, 'assigned_to' => $agent, 'source' => $source,
                // A request needs an answer; a booking or a visit has had one.
                'status' => $stage === 'requested' ? EnquiryStatus::New : EnquiryStatus::Replied,
                'name' => $contact->displayName(), 'email' => $contact->email, 'phone' => $contact->mobile, 'message' => $message,
                'meta' => ['contact_id' => $contact->id, 'visits' => $visits, 'stage' => $stage, 'registered_by' => $registeredBy],
                'received_at' => $at, 'first_replied_at' => $stage === 'requested' ? null : $at,
            ]);

            return app(BuyerScores::class)->rescore($created); // Sprint 47.3
        }
        $meta = $enquiry->meta ?? [];
        // Only a step forward (requested → booked → attended) renames it; a repeat visit keeps the first name.
        $higher = ($order[$stage] ?? 0) > ($order[$meta['stage'] ?? 'attended'] ?? 3);
        $fill = ['meta' => [...$meta, 'visits' => $visits, 'stage' => $higher ? $stage : ($meta['stage'] ?? $stage)], 'assigned_to' => $enquiry->assigned_to ?? $agent];
        if ($stage === 'attended') {
            $fill['meta']['last_visit'] = $at->toIso8601String();
            $fill['meta']['registered_by'] ??= $registeredBy;
        }
        if ($higher) {
            $fill['message'] = $message;
            $fill['source'] = $source;
            if ($enquiry->status === EnquiryStatus::New) {
                $fill['status'] = EnquiryStatus::Replied; // a request answered with a time
                $fill['first_replied_at'] = $enquiry->first_replied_at ?? $at;
            }
        }
        $enquiry->forceFill($fill)->save();

        return app(BuyerScores::class)->rescore($enquiry); // Sprint 47.3
    }

    /** A signed code for one agent's own sign-in link at this listing's inspections (Sprint 45.2). */
    public static function agentCode(Listing $listing, int $userId): string
    {
        return $userId.'-'.substr(hash_hmac('sha256', $listing->id.'|'.$userId, (string) config('app.key')), 0, 12);
    }

    /** The agent from a sign-in link's code, if it is genuine and they are in the listing's agency. */
    public static function agentFromCode(Listing $listing, ?string $code): ?int
    {
        if ($code === null || preg_match('/^(\d+)-[0-9a-f]{12}$/', $code, $m) !== 1 || ! hash_equals(self::agentCode($listing, (int) $m[1]), $code) || $listing->agency_id === null) {
            return null;
        }
        $member = DB::table('agency_user')->where('agency_id', $listing->agency_id)->where('user_id', (int) $m[1])->where('status', 'active')->exists();

        return $member ? (int) $m[1] : null;
    }

    /**
     * The host marks a booking (Sprint 24.2): "Came" records an attendance like a check-in, so the
     * buyer counts in "Who came", the vendor report and the feedback request; changing it back
     * removes an attendance that was only marked.
     */
    public function markBooking(InspectionBooking $booking, string $status): void
    {
        $booking->forceFill(['status' => $status])->save();
        $inspection = $booking->inspection;
        $listing = $inspection?->listing;
        if ($inspection === null || $listing === null) {
            return;
        }
        if ($status === 'attended') {
            $attendance = InspectionAttendance::query()->firstOrCreate(
                ['inspection_id' => $inspection->id, 'contact_id' => $booking->contact_id],
                ['listing_id' => $listing->id, 'booking_id' => $booking->id, 'method' => 'marked', 'share_with_seller' => true,
                    'feedback_token' => Str::random(40), 'checked_in_at' => $inspection->ends_at->isPast() ? $inspection->ends_at : now()],
            );
            if ($attendance->wasRecentlyCreated) {
                $this->outbox->record('inspection', $inspection->id, 'inspection.checked_in', ['listing_id' => $listing->id, 'attendance_id' => $attendance->id, 'method' => 'marked'], $listing->agency_id);
            }

            return;
        }
        InspectionAttendance::query()->where('inspection_id', $inspection->id)->where('booking_id', $booking->id)->where('method', 'marked')->delete();
    }

    /**
     * Other parts of SoldSolo (and later the Listings API webhooks) hear about a changed inspection.
     * Portals already get new times through `listing.inspections_changed` from the model.
     *
     * @param  array<string, mixed>  $extra
     */
    private function changed(Inspection $inspection, string $action, array $extra = []): void
    {
        $this->outbox->record('inspection', $inspection->id, 'inspection.changed', ['listing_id' => $inspection->listing_id, 'action' => $action, ...$extra], $inspection->listing?->agency_id);
    }

    /**
     * Buyer feedback from the link in the thank-you: kept with the attendance and added to the
     * buyer's conversation so the seller or agent can answer.
     *
     * @param  array{opinion: string, price?: string|null, comments?: string|null, wants_contract?: bool}  $data
     */
    public function feedback(InspectionAttendance $attendance, array $data): void
    {
        $attendance->forceFill(['feedback' => $data, 'feedback_at' => now(), 'interest' => $attendance->interest ?? match ($data['opinion']) {
            'love' => 'hot', 'like' => 'warm', default => 'cold',
        }])->save();
        $listing = Listing::acrossAgencies()->find($attendance->listing_id);
        $contact = $attendance->contact;
        if ($listing === null || $contact === null) {
            return;
        }
        app(BuyerScores::class)->rescoreContact($listing->id, $contact->id); // Sprint 47.3
        $lines = ['Feedback after the inspection: '.(Feedback::OPINIONS[$data['opinion']] ?? $data['opinion']).'.'];
        if (($data['price'] ?? null) !== null) {
            $lines[] = 'Price: '.(Feedback::PRICES[$data['price']] ?? $data['price']).'.';
        }
        if (($data['wants_contract'] ?? false) === true) {
            $lines[] = 'Would like the contract.';
        }
        $comments = trim((string) ($data['comments'] ?? ''));
        if ($comments !== '') {
            $lines[] = $comments;
        }
        $conversation = $this->inbox->conversationFor(Inbox::ownerFor($listing), $contact, $listing, 'inspection_feedback', notifyLead: false);
        $this->inbox->receive($conversation, implode("\n", $lines), 'web', 'contact', ['source' => 'Inspection feedback']);
    }

    /**
     * After an inspection: no-shows marked, a thank-you with a feedback form to every attendee, and
     * a summary to the host.
     */
    public function followUp(Inspection $inspection): void
    {
        $listing = $inspection->listing;
        if ($listing === null || $inspection->followed_up_at !== null) {
            return;
        }
        $inspection->forceFill(['followed_up_at' => now()])->save();
        $noShows = InspectionBooking::query()->where('inspection_id', $inspection->id)->where('status', 'booked')->update(['status' => 'no_show', 'updated_at' => now()]);
        $attendances = InspectionAttendance::query()->with('contact')->where('inspection_id', $inspection->id)->get();
        $url = in_array($listing->status, PublicListings::VISIBLE, true) ? $this->public->absoluteUrl($listing) : null;
        foreach ($attendances as $attendance) {
            if ($attendance->contact !== null && $attendance->followed_up_at === null) {
                $this->messages->email($attendance->contact, new AttendeeThanks($attendance, $listing->displayAddress(), $url));
                if ($attendance->contact->email === null) {
                    $this->messages->text($attendance->contact, null, 'Thanks for inspecting '.$listing->displayAddress().' today. Tell the seller what you thought: '.url('/inspection-feedback/'.$attendance->feedback_token));
                }
                $attendance->forceFill(['followed_up_at' => now()])->save();
            }
        }

        $repeat = InspectionAttendance::query()->where('listing_id', $listing->id)->selectRaw('contact_id, count(*) as visits')->groupBy('contact_id')->pluck('visits', 'contact_id');
        $hot = $attendances->filter(fn (InspectionAttendance $a) => $a->interest === 'hot' || (int) ($repeat[$a->contact_id] ?? 0) > 1)
            ->map(fn (InspectionAttendance $a) => $a->share_with_seller ? ($a->contact?->displayName() ?? 'Buyer') : 'a buyer who kept their details private')->values()->all();
        $host = $inspection->host_user_id !== null ? User::query()->find($inspection->host_user_id) : null;
        $host ??= $listing->seller_id !== null ? User::query()->find($listing->seller_id) : null;
        if ($host !== null) {
            $area = $listing->seller_id === $host->id ? 'seller' : InboxAccess::areaFor($host, new Conversation(['agency_id' => $listing->agency_id]));
            Notification::send($host, new HostSummary($inspection, $attendances->count(), $noShows, array_values($hot), url("/{$area}/inspections/{$inspection->id}")));
        }
    }

    public function ensureCheckinToken(Listing $listing): string
    {
        if ($listing->checkin_token === null) {
            $listing->forceFill(['checkin_token' => Str::lower(Str::random(24))])->saveQuietly();
        }

        return (string) $listing->checkin_token;
    }

    private function tellBooked(Inspection $inspection, string $kind, ?int $minutes = null): void
    {
        $inspection->refresh();
        foreach (InspectionBooking::query()->with('contact')->where('inspection_id', $inspection->id)->where('status', 'booked')->get() as $booking) {
            if ($booking->contact === null) {
                continue;
            }
            $this->messages->email($booking->contact, new InspectionUpdate($booking, $kind, $minutes));
            [, $line] = InspectionUpdate::text($kind, InspectionTimes::where($inspection->listing), InspectionTimes::label($inspection), $minutes);
            $conversation = $booking->conversation_id !== null ? Conversation::query()->find($booking->conversation_id) : null;
            $this->messages->text($booking->contact, $conversation, $line, urgent: true);
        }
    }
}
