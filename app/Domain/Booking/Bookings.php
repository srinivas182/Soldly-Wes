<?php

namespace App\Domain\Booking;

use App\Domain\Ads\Ads;
use App\Domain\Booking\Notifications\BookingNotice;
use App\Domain\Contact\Contacts;
use App\Domain\Contact\Models\Contact;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Enums\EnquiryStatus;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inbox\Inbox;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inspection\BuyerMessages;
use App\Domain\Leads\Models\Appraisal;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Pipeline;
use App\Domain\Performance\Jobs\GenerateLeadBrief;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Booking, moving and cancelling calls, video calls and appraisals (Sprint 33.3).
 *
 * A booking makes the person a contact of the agent's, opens an inbox thread with the agent,
 * and for an appraisal adds a deal at "appraisal booked" with the appraisal in the agent's diary.
 * The visitor gets an email and a text with links to move or cancel, and reminders.
 */
class Bookings
{
    public function __construct(
        private readonly BookingSlots $slots,
        private readonly Contacts $contacts,
        private readonly Inbox $inbox,
        private readonly Pipeline $pipeline,
        private readonly BuyerMessages $messages,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{name: string, email: string, mobile?: string|null, address?: string|null, notes?: string|null}  $person
     *
     * @throws ValidationException
     */
    public function book(User $agent, int $agencyId, string $kind, Carbon $start, array $person, string $source = 'agent_site'): Booking
    {
        $address = isset($person['address']) && trim($person['address']) !== '' ? trim($person['address']) : null;
        if ($kind === 'appraisal' && $address === null) {
            throw ValidationException::withMessages(['address' => 'Add the address of the home to appraise.']);
        }
        $booking = DB::transaction(function () use ($agent, $agencyId, $kind, $start, $person, $source, $address): Booking {
            $setting = BookingSetting::query()->where('agency_id', $agencyId)->where('user_id', $agent->id)->lockForUpdate()->first() ?? $this->slots->settings($agencyId, $agent->id);
            if (! $this->slots->isFree($setting, $kind, $start)) {
                throw ValidationException::withMessages(['starts_at' => 'That time has just gone. Choose another.']);
            }
            $end = $start->copy()->utc()->addMinutes(Booking::MINUTES[$kind]);
            $contact = $this->contacts->match(['agency_id' => $agencyId, 'owner_user_id' => null], $person['name'], $person['email'], $person['mobile'] ?? null, 'booking', $kind === 'appraisal' ? 'vendor' : 'buyer');
            $contact->forceFill(['agent_id' => $contact->agent_id ?? $agent->id, 'address' => $contact->address ?? $address])->save();

            $when = $start->copy()->setTimezone($setting->timezone)->format('l j F, g:ia');
            $label = Booking::KINDS[$kind];
            $enquiry = Enquiry::acrossAgencies()->create([
                'agency_id' => $agencyId, 'assigned_to' => $agent->id, 'source' => EnquirySource::Storefront, 'status' => EnquiryStatus::New,
                'name' => $person['name'], 'email' => $person['email'], 'phone' => $person['mobile'] ?? null,
                'message' => trim("Booked: {$label}, {$when}.".($address !== null ? "\nHome: {$address}" : '').(filled($person['notes'] ?? null) ? "\n".$person['notes'] : '')),
                'meta' => ['page' => 'booking'], 'received_at' => now(),
            ]);
            $conversation = $this->inbox->fromEnquiry($enquiry, null);

            $deal = null;
            $appraisal = null;
            if ($kind === 'appraisal') {
                $deal = PipelineDeal::query()->create([
                    'agency_id' => $agencyId, 'agent_id' => $agent->id, 'contact_id' => $contact->id, 'name' => $person['name'], 'email' => $person['email'],
                    'phone' => $person['mobile'] ?? null, 'address' => (string) $address, 'source' => 'booking', 'stage' => 'appraisal_booked',
                    'message' => $person['notes'] ?? null,
                ]);
                $deal->forceFill(['stage_changed_at' => now()])->save();
                $appraisal = $deal->appraisals()->create(['agent_id' => $agent->id, 'starts_at' => $start->copy()->utc(), 'minutes' => Booking::MINUTES['appraisal'], 'location' => (string) $address]);
                $this->pipeline->activity($deal, null, 'appraisal', "Booked online for {$when}");
            }

            return Booking::query()->create([
                'agency_id' => $agencyId, 'user_id' => $agent->id, 'contact_id' => $contact->id, 'conversation_id' => $conversation->id,
                'pipeline_deal_id' => $deal?->id, 'appraisal_id' => $appraisal?->id, 'kind' => $kind, 'starts_at' => $start->copy()->utc(), 'ends_at' => $end,
                'address' => $kind === 'appraisal' ? $address : null, 'notes' => $person['notes'] ?? null, 'token' => Str::random(40), 'source' => $source,
            ]);
        });

        $this->tellVisitor($booking, 'booked');
        $agent->notify(new BookingNotice("New booking: {$booking->label()}, {$this->when($booking)}", [
            "{$booking->contact->displayName()} booked a ".strtolower($booking->label())." with you for {$this->when($booking)}.",
            $booking->address !== null ? "Home: {$booking->address}" : 'They expect you to '.($booking->kind === 'video' ? 'start the video call.' : 'call them.'),
        ], 'See it in your inbox', url('/agent/inbox/'.$booking->conversation_id)));
        $this->audit->log('booking.made', $booking, [], ['kind' => $kind, 'agent' => $agent->id], null);

        Ads::credit($agencyId, 'booking'); // from one of the agency's ads, in this visit (Sprint 33.8)
        GenerateLeadBrief::dispatch('booking', $booking->id)->afterCommit(); // Sprint 33.7: the agent's brief for this booking

        return $booking;
    }

    /** @throws ValidationException */
    public function move(Booking $booking, Carbon $start, string $by): void
    {
        $this->assertOpen($booking);
        $setting = $this->slots->settings($booking->agency_id, $booking->user_id);
        if (! $this->slots->isFree($setting, $booking->kind, $start, $booking->id)) {
            throw ValidationException::withMessages(['starts_at' => 'That time isn’t free. Choose another.']);
        }
        $old = $this->when($booking);
        $booking->forceFill(['starts_at' => $start->copy()->utc(), 'ends_at' => $start->copy()->utc()->addMinutes(Booking::MINUTES[$booking->kind]), 'reminded_day_at' => null, 'reminded_soon_at' => null])->save();
        if ($booking->appraisal_id !== null) {
            Appraisal::query()->whereKey($booking->appraisal_id)->update(['starts_at' => $booking->starts_at]);
        }
        $this->tellVisitor($booking, 'moved');
        $booking->agent->notify(new BookingNotice("Booking moved: {$booking->contact->displayName()}", ["{$booking->contact->displayName()}’s ".strtolower($booking->label())." moved from {$old} to {$this->when($booking)}."]));
        $this->audit->log('booking.moved', $booking, ['by' => $by], [], null);
    }

    /** @throws ValidationException */
    public function cancel(Booking $booking, string $by, ?string $reason = null): void
    {
        $this->assertOpen($booking);
        $booking->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $by])->save();
        if ($booking->appraisal_id !== null) {
            Appraisal::query()->whereKey($booking->appraisal_id)->update(['cancelled_at' => now()]);
        }
        if ($by === 'agent') {
            $this->tellVisitor($booking, 'cancelled', $reason);
        } else {
            $booking->agent->notify(new BookingNotice("Booking cancelled: {$booking->contact->displayName()}", ["{$booking->contact->displayName()} cancelled their ".strtolower($booking->label())." on {$this->when($booking)}."]));
        }
        $this->audit->log('booking.cancelled', $booking, [], ['by' => $by], null);
    }

    /** The agent marks how it went. */
    public function mark(Booking $booking, string $status): void
    {
        if (! in_array($status, ['completed', 'no_show'], true) || $booking->status !== 'booked' || $booking->starts_at->isFuture()) {
            throw ValidationException::withMessages(['status' => 'You can mark a booking once its time has started.']);
        }
        $booking->forceFill(['status' => $status])->save();
    }

    /** Every few minutes: a reminder the day before (24 hours) and an hour before. Returns how many were sent. */
    public function remind(): int
    {
        $sent = 0;
        foreach (Booking::query()->with(['contact', 'agent'])->where('status', 'booked')->whereNull('reminded_day_at')->whereBetween('starts_at', [now()->addHours(3), now()->addDay()])->get() as $b) {
            $this->tellVisitor($b, 'reminder');
            $b->forceFill(['reminded_day_at' => now()])->save();
            $sent++;
        }
        foreach (Booking::query()->with(['contact', 'agent'])->where('status', 'booked')->whereNull('reminded_soon_at')->whereBetween('starts_at', [now(), now()->addMinutes(70)])->get() as $b) {
            $this->messages->text($b->contact, $this->conversation($b), 'Reminder: your '.strtolower($b->label())." with {$b->agent->name} is at ".$b->starts_at->copy()->setTimezone($this->tz($b))->format('g:ia').'.');
            $b->forceFill(['reminded_soon_at' => now()])->save();
            $sent++;
        }

        return $sent;
    }

    public function when(Booking $booking): string
    {
        return $booking->when($this->tz($booking));
    }

    public function tz(Booking $booking): string
    {
        return (string) (BookingSetting::query()->where('agency_id', $booking->agency_id)->where('user_id', $booking->user_id)->value('timezone') ?? 'Australia/Sydney');
    }

    public function manageUrl(Booking $booking): string
    {
        return url('/bookings/'.$booking->token);
    }

    /** @throws ValidationException */
    private function assertOpen(Booking $booking): void
    {
        if ($booking->status !== 'booked' || $booking->starts_at->isPast()) {
            throw ValidationException::withMessages(['booking' => 'This booking can no longer be changed.']);
        }
    }

    private function tellVisitor(Booking $booking, string $what, ?string $reason = null): void
    {
        $booking->loadMissing(['contact', 'agent']);
        $contact = $booking->contact;
        $agent = $booking->agent->name;
        $label = strtolower($booking->label());
        $when = $this->when($booking);
        $video = $booking->kind === 'video' ? BookingSetting::query()->where('agency_id', $booking->agency_id)->where('user_id', $booking->user_id)->value('video_link') : null;
        [$subject, $lines, $text] = match ($what) {
            'booked' => ["Booked: {$booking->label()} with {$agent}, {$when}", ["You’re booked for a {$label} with {$agent} on {$when}.", $this->how($booking, $video)], "You're booked: {$label} with {$agent}, {$when}. Change or cancel: {$this->manageUrl($booking)}"],
            'moved' => ["New time: {$booking->label()} with {$agent}", ["Your {$label} with {$agent} is now on {$when}.", $this->how($booking, $video)], "New time for your {$label} with {$agent}: {$when}."],
            'cancelled' => ["Cancelled: {$booking->label()} with {$agent}", array_values(array_filter(["{$agent} had to cancel your {$label} on {$when}.", $reason, 'Choose another time when it suits you.'])), "{$agent} had to cancel your {$label} on {$when}. Sorry. Book again any time."],
            default => ["Tomorrow: {$booking->label()} with {$agent}", ["A reminder: your {$label} with {$agent} is on {$when}.", $this->how($booking, $video)], "Reminder: {$label} with {$agent}, {$when}. Change or cancel: {$this->manageUrl($booking)}"],
        };
        $this->messages->email($contact, new BookingNotice($subject, $lines, $what === 'cancelled' ? null : 'Add to calendar, move or cancel', $what === 'cancelled' ? null : $this->manageUrl($booking)));
        $this->messages->text($contact, $this->conversation($booking), $text, urgent: $what === 'cancelled');
    }

    private function how(Booking $booking, mixed $video): string
    {
        return match ($booking->kind) {
            'appraisal' => "{$booking->agent->name} will come to {$booking->address}.",
            'video' => is_string($video) && $video !== '' ? "Join the video call here: {$video}" : "{$booking->agent->name} will send you a link to join.",
            default => "{$booking->agent->name} will call you".($booking->contact->mobile !== null ? ' on your mobile.' : '.'),
        };
    }

    private function conversation(Booking $booking): ?Conversation
    {
        return $booking->conversation_id !== null ? Conversation::query()->find($booking->conversation_id) : null;
    }
}
