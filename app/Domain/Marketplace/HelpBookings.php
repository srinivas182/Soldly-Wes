<?php

namespace App\Domain\Marketplace;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Billing\Stripe\StripeException;
use App\Domain\Contact\Phone;
use App\Domain\Esign\Envelopes;
use App\Domain\Esign\Models\Envelope;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Inspection\Inspections;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketplace\Models\HelpTask;
use App\Domain\Marketplace\Models\HelpTaskOffer;
use App\Domain\Marketplace\Notifications\HelpTaskNotice;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\BusinessHours;
use App\Domain\Shared\Outbox\Outbox;
use App\Domain\Valuation\Models\PriceEstimate;
use App\Domain\Vault\Vault;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Booking a Get Help task (Sprint 10.2): the seller picks an agency from the ranked shortlist and
 * a time; the task is offered to that agency first and handed on down the list if it declines or
 * doesn't answer in time (urgent jobs go to several agencies at once and the first to accept wins);
 * a task agreement is signed; and the agency's own Stripe account is charged only when the seller
 * confirms the job is done. Assisted sellers book included tasks at no charge.
 */
class HelpBookings
{
    public function __construct(
        private readonly MarketplaceRanking $ranking,
        private readonly HelpPayments $payments,
        private readonly TaskAgreements $agreements,
        private readonly AuditLogger $audit,
        private readonly Outbox $outbox,
    ) {}

    /** Whether this property's package includes the task (Assisted: hosting and negotiating). */
    public static function included(?Listing $listing, string $taskType): bool
    {
        return $listing !== null && $listing->package?->slug === 'assisted' && (bool) config("marketplace.tasks.{$taskType}.assisted", false);
    }

    /**
     * The ranked shortlist for a property, with what the seller sees about each agency.
     *
     * @return list<array<string, mixed>>
     */
    public function shortlist(Suburb $suburb, string $taskType, bool $included): array
    {
        return $this->ranking->rank($suburb, $taskType, ! $included);
    }

    /**
     * @param  array{agency_id: int, scheduled_for?: string|null, due_by?: string|null, notes?: string|null, mobile: string, agree: bool}  $data
     */
    public function book(User $seller, Listing|PriceEstimate $property, string $taskType, array $data): HelpTask
    {
        $task = (array) config("marketplace.tasks.{$taskType}");
        abort_if($task === [], 404);
        [$suburb, $address, $state, $listing] = $this->property($property);
        if ($suburb === null) {
            throw ValidationException::withMessages(['agency_id' => 'We could not find the suburb for this property.']);
        }
        $mobile = Phone::normalise($data['mobile']);
        if (! Phone::isMobile($mobile)) {
            throw ValidationException::withMessages(['mobile' => 'Enter an Australian mobile, so the agent can reach you.']);
        }
        $included = self::included($listing, $taskType);
        $ranked = $this->shortlist($suburb, $taskType, $included);
        $chosen = collect($ranked)->first(fn ($r) => $r['marketplace']->agency_id === (int) $data['agency_id']);
        if ($chosen === null) {
            throw ValidationException::withMessages(['agency_id' => 'That agency isn\'t available for this job. Choose another.']);
        }

        $tz = (string) config("sale.timezones.{$state}", 'Australia/Sydney');
        $scheduled = null;
        $dueBy = null;
        if ($task['scheduled']) {
            $scheduled = isset($data['scheduled_for']) ? Carbon::parse((string) $data['scheduled_for'], $tz) : null;
            if ($scheduled === null || $scheduled->isPast()) {
                throw ValidationException::withMessages(['scheduled_for' => 'Choose a date and time in the future.']);
            }
            if (! $chosen['marketplace']->availableAt($scheduled->copy()->setTimezone($tz))) {
                throw ValidationException::withMessages(['scheduled_for' => 'That agency doesn\'t work at that time. Choose a time within their hours.']);
            }
        } else {
            $dueBy = isset($data['due_by']) ? Carbon::parse((string) $data['due_by'], $tz)->startOfDay() : now($tz)->addDays(7)->startOfDay();
        }
        if (! $data['agree']) {
            throw ValidationException::withMessages(['agree' => 'Please read and agree to how Get Help works.']);
        }
        $urgent = $scheduled !== null && $scheduled->isBefore(now()->addHours((int) config('marketplace.urgent_within_hours', 48)));

        $help = DB::transaction(function () use ($seller, $property, $listing, $suburb, $address, $state, $taskType, $chosen, $ranked, $scheduled, $dueBy, $data, $mobile, $included, $urgent): HelpTask {
            $help = HelpTask::query()->create([
                'seller_id' => $seller->id,
                'listing_id' => $listing?->id,
                'price_estimate_id' => $property instanceof PriceEstimate ? $property->id : null,
                'suburb_id' => $suburb->id,
                'address' => $address,
                'state' => $state,
                'task_type' => $taskType,
                'price_cents' => $chosen['service']->price_cents,
                'assisted' => $included,
                'urgent' => $urgent,
                'scheduled_for' => $scheduled?->utc(),
                'due_by' => $dueBy,
                'notes' => $data['notes'] ?? null,
                'seller_mobile' => $mobile,
                'status' => 'requested',
                'agreement_accepted_at' => now(),
            ]);
            // The chosen agency first, then the rest of the ranked list.
            $order = array_merge([$chosen], array_values(array_filter($ranked, fn ($r) => $r !== $chosen)));
            foreach ($order as $i => $row) {
                HelpTaskOffer::query()->create(['help_task_id' => $help->id, 'agency_id' => $row['marketplace']->agency_id, 'rank' => $i + 1,
                    'price_cents' => $row['service']->price_cents, 'score' => ['total' => $row['score'], 'parts' => $row['parts'], 'distance_km' => round($row['distance'], 1)]]);
            }

            return $help;
        });
        $this->audit->log('help_task.requested', $help, [], ['task' => $taskType, 'agency' => $chosen['marketplace']->agency_id, 'assisted' => $included], $seller);
        $this->outbox->record('help_task', $help->id, 'help_task.requested', ['task' => $taskType]);

        if ($included || $help->price_cents === 0) {
            $this->startOffering($help);
        }

        return $help->refresh();
    }

    public function cardSaved(HelpTask $task, string $sessionId): bool
    {
        if ($task->status !== 'requested' && $task->status !== 'payment_failed') {
            return true;
        }
        if (! $this->payments->completeSetup($task, $sessionId)) {
            return false;
        }
        if ($task->status === 'payment_failed') {
            $this->confirm($task, null); // try the charge again with the new card

            return true;
        }
        $this->startOffering($task);

        return true;
    }

    /** Offers the task: to the next agency in line, or to several at once when urgent. */
    public function startOffering(HelpTask $task): void
    {
        $waiting = $task->offers()->where('response', 'waiting')->whereNull('offered_at')->get();
        $batch = $task->urgent ? $waiting->take((int) config('marketplace.urgent_fanout', 5)) : $waiting->take(1);
        if ($batch->isEmpty()) {
            $this->unmatched($task);

            return;
        }
        $task->forceFill(['status' => 'offered', 'first_offered_at' => $task->first_offered_at ?? now()])->save();
        foreach ($batch as $offer) {
            $offer->forceFill(['offered_at' => now(), 'expires_at' => $this->deadline($task)])->save();
            $this->notifyAgency($offer);
        }
    }

    public function accept(HelpTask $task, Agency $agency, ?User $by): void
    {
        DB::transaction(function () use ($task, $agency, $by): void {
            $task = HelpTask::query()->lockForUpdate()->findOrFail($task->id);
            $offer = HelpTaskOffer::query()->where('help_task_id', $task->id)->where('agency_id', $agency->id)->lockForUpdate()->first();
            if ($task->status !== 'offered' || $offer === null || ! in_array($offer->response, ['waiting', 'suggested'], true) || $offer->offered_at === null) {
                throw ValidationException::withMessages(['job' => $task->agency_id !== null && $task->agency_id !== $agency->id ? 'Another agency took this job first.' : 'This job is no longer open.']);
            }
            if ($offer->expires_at !== null && $offer->expires_at->isPast()) {
                throw ValidationException::withMessages(['job' => 'The time to accept this job has passed.']);
            }
            $offer->forceFill(['response' => 'accepted', 'responded_at' => now()])->save();
            HelpTaskOffer::query()->where('help_task_id', $task->id)->where('id', '!=', $offer->id)->whereIn('response', ['waiting', 'suggested'])->update(['response' => 'withdrawn', 'updated_at' => now()]);
            $agent = ($by !== null ? AgentProfile::acrossAgencies()->where('agency_id', $agency->id)->where('user_id', $by->id)->where('marketplace', true)->first() : null)
                ?? AgentProfile::acrossAgencies()->where('agency_id', $agency->id)->where('marketplace', true)->orderBy('position')->first();
            $task->forceFill(['status' => 'accepted', 'agency_id' => $agency->id, 'agent_profile_id' => $agent?->id, 'price_cents' => $offer->price_cents, 'accepted_at' => now()])->save();
        });
        $task->refresh();
        app(AgencyStats::class)->forget($agency->id);
        $this->audit->log('help_task.accepted', $task, [], ['agency' => $agency->id], $by);
        $this->outbox->record('help_task', $task->id, 'help_task.accepted', ['agency_id' => $agency->id], $agency->id);

        // Signboards are not agency work: no task agreement.
        if (! (bool) config("marketplace.tasks.{$task->task_type}.licensed", true)) {
            $this->booked($task);

            return;
        }
        // An urgent job taken by an agency the seller didn't choose: the seller confirms it first (decision 6).
        $chosen = $task->offers()->where('rank', 1)->value('agency_id');
        if ($task->urgent && $task->seller_approved_at === null && $chosen !== $agency->id) {
            $task->forceFill(['status' => 'approve'])->save();
            $this->tellSeller($task, "{$agency->name} can do your {$task->label()}", [
                "{$agency->name} can do your {$task->label()} at {$task->address}".($task->when() ? ", {$task->when()}" : '').' for '.($task->assisted ? 'no charge (it is in your package)' : Models\AgencyService::money($task->price_cents)).'.',
                'Please confirm on your Get Help page, or cancel at no cost.',
            ], 'Confirm');

            return;
        }
        $this->afterAccepted($task);
    }

    /** The seller confirms the agency that took an urgent job. */
    public function approve(HelpTask $task, User $seller): void
    {
        if ($task->status !== 'approve') {
            throw ValidationException::withMessages(['job' => 'There is nothing to confirm.']);
        }
        $task->forceFill(['seller_approved_at' => now(), 'status' => 'accepted'])->save();
        $this->audit->log('help_task.approved', $task, [], ['agency' => $task->agency_id], $seller);
        $this->afterAccepted($task);
    }

    private function afterAccepted(HelpTask $task): void
    {
        $agency = $task->agency;
        $guide = config('marketplace.agreements.'.$task->state);
        $wait = is_array($guide) ? (int) ($guide['wait_business_days'] ?? 0) : 0;
        // Urgent jobs can't wait a business day: the guide goes with the agreement (the lawyer confirms this per state).
        if ($task->listing_id !== null && $wait > 0 && ! $task->urgent) {
            $task->forceFill(['agreement_due_at' => $this->businessDays(now(), $wait, $task->state)])->save();
            $this->tellSeller($task, "{$agency?->name} accepted your job", [
                "{$agency?->name} will do your {$task->label()} at {$task->address}".($task->when() ? ", {$task->when()}" : '').'.',
                "Before you sign the task agreement, please read the guide \"{$guide['guide']}\": {$guide['guide_url']}",
                'We\'ll send the task agreement to sign on '.$task->agreement_due_at?->copy()->setTimezone((string) config("sale.timezones.{$task->state}", 'Australia/Sydney'))->format('l j F').'.',
            ]);

            return;
        }
        $this->sendAgreement($task);
    }

    public function decline(HelpTask $task, Agency $agency, User $by, ?string $reason): void
    {
        $offer = HelpTaskOffer::query()->where('help_task_id', $task->id)->where('agency_id', $agency->id)->where('response', 'waiting')->whereNotNull('offered_at')->firstOrFail();
        $offer->forceFill(['response' => 'declined', 'responded_at' => now(), 'decline_reason' => $reason])->save();
        app(AgencyStats::class)->forget($agency->id);
        $this->audit->log('help_task.declined', $task, [], ['agency' => $agency->id, 'reason' => $reason], $by);
        $this->moveOn($task->refresh(), "{$agency->name} can't do it");
    }

    /** The agency can't do the time asked but suggests another; the seller decides. */
    public function suggest(HelpTask $task, Agency $agency, User $by, Carbon $when): void
    {
        $offer = HelpTaskOffer::query()->where('help_task_id', $task->id)->where('agency_id', $agency->id)->where('response', 'waiting')->whereNotNull('offered_at')->firstOrFail();
        if ($task->scheduled_for === null || $when->isPast()) {
            throw ValidationException::withMessages(['suggested_for' => 'Suggest a time in the future.']);
        }
        $offer->forceFill(['response' => 'suggested', 'responded_at' => now(), 'suggested_for' => $when->utc(), 'expires_at' => now()->addHours($task->urgent ? 1 : 24)])->save();
        app(AgencyStats::class)->forget($agency->id);
        $this->audit->log('help_task.time_suggested', $task, [], ['agency' => $agency->id, 'when' => $when->toIso8601String()], $by);
        $tz = (string) config("sale.timezones.{$task->state}", 'Australia/Sydney');
        $this->tellSeller($task, "{$agency->name} suggests another time", [
            "{$agency->name} can't do {$task->when()}, but can do ".$when->copy()->setTimezone($tz)->format('l j F, g:ia').'.',
            'Take that time, or say no and we\'ll ask the next agency.',
        ], 'Choose');
    }

    public function answerSuggestion(HelpTask $task, int $offerId, bool $take, User $seller): void
    {
        $offer = HelpTaskOffer::query()->where('help_task_id', $task->id)->where('response', 'suggested')->whereNotNull('suggested_for')->findOrFail($offerId);
        if (! $take || $task->status !== 'offered') {
            $offer->forceFill(['response' => 'declined', 'decline_reason' => 'The seller kept the original time.'])->save();
            $this->moveOn($task->refresh(), "{$offer->agency->name} couldn't do that time");

            return;
        }
        $task->forceFill(['scheduled_for' => $offer->suggested_for, 'seller_approved_at' => now()])->save();
        $this->audit->log('help_task.time_taken', $task, [], ['agency' => $offer->agency_id], $seller);
        $this->accept($task->refresh(), $offer->agency, null);
    }

    /** The task agreement goes out: e-signed for a listing, or already agreed at booking for a price review on an estimate. */
    public function sendAgreement(HelpTask $task): void
    {
        $pdf = $this->agreements->pdf($task);
        if ($task->listing === null) {
            $path = 'help-tasks/'.$task->id.'/task-agreement.pdf';
            Storage::disk((string) config('compliance.vault.disk', 'local'))->put($path, $pdf);
            $task->forceFill(['agreement_path' => $path])->save();
            $this->booked($task);

            return;
        }
        $version = app(Vault::class)->store($task->listing, $pdf, 'task-agreement-'.$task->id.'.pdf', 'other', null, null, ['role' => 'seller', 'title' => 'Get Help task agreement: '.$task->label()]);
        $envelope = app(Envelopes::class)->send($task->listing, $version->document, 'task_agreement', [
            ['role' => 'seller', 'name' => $task->seller->name, 'email' => $task->seller->email, 'mobile' => (string) $task->seller_mobile],
        ], false, null, platform: true);
        $task->forceFill(['status' => 'agreement_sent', 'document_id' => $version->document_id, 'envelope_id' => $envelope->id, 'agreement_due_at' => null])->save();
        $guide = config("marketplace.agreements.{$task->state}");
        $this->tellSeller($task, 'Sign your Get Help task agreement', [
            "{$task->agency?->name} accepted your {$task->label()} at {$task->address}.",
            is_array($guide) && $task->urgent ? "Before you sign, please read the guide \"{$guide['guide']}\": {$guide['guide_url']}" : '',
            'Please sign the short task agreement. We sent the signing link to your email; it is also in your Get Help page.',
        ]);
    }

    public function envelopeFinished(Envelope $envelope): void
    {
        $task = HelpTask::query()->where('envelope_id', $envelope->id)->first();
        if ($task === null || $task->status !== 'agreement_sent') {
            return;
        }
        if ($envelope->status === 'completed') {
            $this->booked($task);
        } elseif (in_array($envelope->status, ['declined', 'voided'], true)) {
            $this->cancel($task, 'seller', 'The task agreement was not signed.', null);
        }
    }

    private function booked(HelpTask $task): void
    {
        $task->forceFill(['status' => 'booked', 'booked_at' => now()])->save();
        $this->putOpenHomeOnListing($task);
        $this->outbox->record('help_task', $task->id, 'help_task.booked', [], $task->agency_id);
        $this->tellSeller($task, "Booked: {$task->label()}", ["{$task->agency?->name} is booked for your {$task->label()} at {$task->address}".($task->when() ? ", {$task->when()}" : '').'.']);
        $this->tellAgency($task, "Booked: {$task->label()} at {$task->address}", ['The task agreement is done. The job is booked.']);
    }

    /**
     * A booked "Host an open home" job puts the open home on the seller's listing, hosted by the agent,
     * so buyers can book it and check-ins are recorded (Sprint 24.3). Cancelling the job cancels it.
     */
    private function putOpenHomeOnListing(HelpTask $task): void
    {
        $listing = $task->task_type === 'host_open_home' && $task->listing_id !== null ? Listing::acrossAgencies()->find($task->listing_id) : null;
        $host = $task->agent?->user;
        if ($listing === null || $host === null || $task->scheduled_for === null || $task->scheduled_for->isPast()) {
            return;
        }
        $exists = Inspection::query()->withoutGlobalScopes()->where('listing_id', $listing->id)->where('starts_at', $task->scheduled_for)->whereNull('cancelled_at')->exists();
        if ($exists) {
            return;
        }
        try {
            app(Inspections::class)->schedule($listing, ['starts_at' => $task->scheduled_for->copy(), 'ends_at' => $task->scheduled_for->copy()->addMinutes(30),
                'notes' => 'Hosted by '.($task->agency->name ?? 'the agency').' (Get Help job)'], $host);
        } catch (ValidationException $e) {
            report($e); // the agent's calendar is busy: the job page still links to Inspections to add it
        }
    }

    private function takeOpenHomeOffListing(HelpTask $task): void
    {
        $host = $task->agent?->user;
        if ($task->task_type !== 'host_open_home' || $task->listing_id === null || $task->scheduled_for === null || $host === null) {
            return;
        }
        $inspection = Inspection::query()->withoutGlobalScopes()->where('listing_id', $task->listing_id)->where('starts_at', $task->scheduled_for)
            ->where('host_user_id', $host->id)->whereNull('cancelled_at')->first();
        if ($inspection !== null) {
            app(Inspections::class)->cancel($inspection, $host);
        }
    }

    /**
     * The agency marks the job done (with proof from Sprint 10.3).
     *
     * @param  array<string, mixed>  $proof
     */
    public function done(HelpTask $task, User $by, ?string $note, array $proof = []): void
    {
        if ($task->status !== 'booked') {
            throw ValidationException::withMessages(['job' => 'Only booked jobs can be marked done.']);
        }
        // Not before it has happened: the seller is charged when it is confirmed (Sprint 24.3).
        if ($task->scheduled_for !== null && $task->scheduled_for->isFuture()) {
            throw ValidationException::withMessages(['job' => "You can mark it done once the job has happened ({$task->when()})."]);
        }
        $task->forceFill(['status' => 'done', 'done_at' => now(), 'done_note' => $note, 'proof' => $proof])->save();
        $this->audit->log('help_task.done', $task, [], ['note' => $note, 'proof' => array_keys($proof)], $by);
        $this->outbox->record('help_task', $task->id, 'help_task.done', [], $task->agency_id);
        $this->tellSeller($task, "Done: {$task->label()}", [
            "{$task->agency?->name} says your {$task->label()} is done.",
            $task->assisted || $task->price_cents === 0 ? 'Please confirm it was done.' : 'Please confirm, and your card will be charged '.Models\AgencyService::money($task->price_cents).'. If something is wrong, tell us before you confirm.',
            'If we don\'t hear from you in '.(int) config('marketplace.auto_confirm_hours', 48).' hours, it is confirmed.',
        ]);
    }

    /** The seller confirms (or it is confirmed automatically): the agency's Stripe account is charged. */
    public function confirm(HelpTask $task, ?User $by): void
    {
        if (! in_array($task->status, ['done', 'payment_failed'], true)) {
            throw ValidationException::withMessages(['job' => 'There is nothing to confirm.']);
        }
        if (! $task->assisted && $task->price_cents > $task->charged_cents) {
            try {
                $this->payments->charge($task, $task->price_cents - $task->charged_cents, 'job');
            } catch (StripeException $e) {
                $task->forceFill(['status' => 'payment_failed'])->save();
                $this->tellSeller($task, 'Your card didn\'t go through', ["We couldn't charge your card for the {$task->label()}: {$e->getMessage()}", 'Please add another card.'], 'Add a card');

                return;
            }
        }
        $task->forceFill(['status' => 'confirmed', 'confirmed_at' => now()])->save();
        if ($task->agency_id !== null) {
            app(AgencyStats::class)->forget($task->agency_id);
        }
        $this->audit->log('help_task.confirmed', $task, [], ['charged' => $task->charged_cents, 'fee' => $task->fee_cents], $by);
        $this->outbox->record('help_task', $task->id, 'help_task.confirmed', ['charged_cents' => $task->charged_cents], $task->agency_id);
        $this->tellAgency($task, "Confirmed: {$task->label()} at {$task->address}", [$task->assisted ? 'This Assisted job is on your monthly '.Brand::name().' statement.' : 'The seller confirmed. The payment is on its way to your Stripe account.']);
    }

    /**
     * Cancels a task. A seller cancelling a booked job inside the free window pays the late share;
     * an agency cancelling refunds anything charged and counts against its ranking.
     */
    public function cancel(HelpTask $task, string $by, string $reason, ?User $user): void
    {
        if (in_array($task->status, ['confirmed', 'cancelled', 'unmatched'], true)) {
            throw ValidationException::withMessages(['job' => 'This job can no longer be cancelled.']);
        }
        if ($by === 'seller' && $task->status === 'booked' && ! $task->assisted && $task->scheduled_for !== null
            && $task->scheduled_for->isBefore(now()->addHours((int) config('marketplace.free_cancel_hours', 24)))) {
            $late = (int) round($task->price_cents * (int) config('marketplace.late_cancel_bps', 5000) / 10000);
            try {
                $this->payments->charge($task, $late, 'late-cancel');
            } catch (Throwable $e) {
                report($e);
            }
        }
        if ($by === 'agency' && $task->charged_cents > $task->refunded_cents) {
            $this->payments->refund($task, $task->charged_cents - $task->refunded_cents);
        }
        $wasBooked = $task->status === 'booked';
        $task->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $by, 'cancel_reason' => $reason])->save();
        if ($wasBooked) {
            $this->takeOpenHomeOffListing($task);
        }
        HelpTaskOffer::query()->where('help_task_id', $task->id)->where('response', 'waiting')->update(['response' => 'withdrawn', 'updated_at' => now()]);
        if ($task->envelope_id !== null) {
            Envelope::query()->whereKey($task->envelope_id)->where('status', 'sent')->update(['status' => 'voided', 'voided_at' => now(), 'void_reason' => 'Get Help task cancelled']);
        }
        if ($task->agency_id !== null) {
            app(AgencyStats::class)->forget($task->agency_id);
        }
        $this->audit->log('help_task.cancelled', $task, [], ['by' => $by, 'reason' => $reason, 'charged' => $task->charged_cents], $user);
        $this->outbox->record('help_task', $task->id, 'help_task.cancelled', ['by' => $by], $task->agency_id);
        if ($by === 'seller') {
            $this->tellAgency($task, "Cancelled: {$task->label()} at {$task->address}", ["The seller cancelled: {$reason}"]);
        } else {
            $this->tellSeller($task, "Cancelled: {$task->label()}", [$by === 'agency' ? "{$task->agency?->name} had to cancel: {$reason}" : $reason, 'You have not been charged for it. You can book another agency from your Get Help page.']);
        }
    }

    /**
     * Every few minutes: offers past their time pass to the next agency; urgent jobs nobody took
     * are given up; agreements due after the guide wait go out; jobs done for 48 hours are confirmed.
     *
     * @return array{missed: int, agreements: int, confirmed: int}
     */
    public function tick(): array
    {
        $missed = 0;
        HelpTaskOffer::query()->where('response', 'waiting')->whereNotNull('offered_at')->where('expires_at', '<', now())->with('task')->get()
            ->each(function (HelpTaskOffer $offer) use (&$missed): void {
                $offer->forceFill(['response' => 'missed', 'responded_at' => now()])->save();
                app(AgencyStats::class)->forget($offer->agency_id);
                $missed++;
                $this->moveOn($offer->task, 'The agency didn\'t answer in time');
            });
        HelpTaskOffer::query()->where('response', 'suggested')->where('expires_at', '<', now())->with('task')->get()
            ->each(function (HelpTaskOffer $offer): void {
                $offer->forceFill(['response' => 'declined', 'decline_reason' => 'The seller didn\'t answer the suggested time.'])->save();
                $this->moveOn($offer->task, 'We didn\'t hear back about the other time');
            });
        $agreements = 0;
        HelpTask::query()->where('status', 'accepted')->whereNotNull('agreement_due_at')->where('agreement_due_at', '<=', now())->each(function (HelpTask $task) use (&$agreements): void {
            $this->sendAgreement($task);
            $agreements++;
        });
        $confirmed = 0;
        HelpTask::query()->where('status', 'done')->where('done_at', '<', now()->subHours((int) config('marketplace.auto_confirm_hours', 48)))->each(function (HelpTask $task) use (&$confirmed): void {
            $this->confirm($task, null);
            $confirmed++;
        });

        return ['missed' => $missed, 'agreements' => $agreements, 'confirmed' => $confirmed];
    }

    private function moveOn(HelpTask $task, string $why): void
    {
        if ($task->status !== 'offered') {
            return;
        }
        $open = $task->offers()->whereIn('response', ['waiting', 'suggested'])->whereNotNull('offered_at')->exists();
        if ($task->urgent) {
            if ($open) {
                return;
            }
            // The next five, until two hours have gone by (decision 6).
            $giveUp = $task->first_offered_at?->copy()->addMinutes((int) config('marketplace.urgent_give_up_minutes', 120));
            if ($giveUp !== null && $giveUp->isFuture() && $task->offers()->where('response', 'waiting')->whereNull('offered_at')->exists()) {
                $this->startOffering($task);

                return;
            }
            $this->unmatched($task);

            return;
        }
        if ($open) {
            return;
        }
        $next = $task->offers()->where('response', 'waiting')->whereNull('offered_at')->first();
        if ($next === null) {
            $this->unmatched($task);

            return;
        }
        $next->forceFill(['offered_at' => now(), 'expires_at' => $this->deadline($task)])->save();
        $this->notifyAgency($next);
        $this->tellSeller($task, "Your {$task->label()}: we've asked another agency", ["{$why}, so we've asked {$next->agency->name} (".($task->assisted ? 'included in your package' : Models\AgencyService::money($next->price_cents)).'). You will only pay their price if they do the job.']);
    }

    private function unmatched(HelpTask $task): void
    {
        $task->forceFill(['status' => 'unmatched'])->save();
        HelpTaskOffer::query()->where('help_task_id', $task->id)->where('response', 'waiting')->update(['response' => 'withdrawn', 'updated_at' => now()]);
        $this->tellSeller($task, "No agency could take your {$task->label()}", [
            'None of the local agencies could take this job at that time. You haven\'t been charged.',
            $task->urgent ? 'Urgent jobs are hard to fill at short notice. Try the next day or two: agencies have more room with more notice.' : 'Try another time from your Get Help page.',
        ]);
    }

    private function deadline(HelpTask $task): Carbon
    {
        if ($task->urgent) {
            $deadline = now()->addMinutes((int) config('marketplace.urgent_minutes', 60));
            $giveUp = ($task->first_offered_at ?? now())->copy()->addMinutes((int) config('marketplace.urgent_give_up_minutes', 120));
            $deadline = $deadline->isAfter($giveUp) ? $giveUp : $deadline;
            // Not after the job starts (Sprint 24.3: a 2:45pm job said "answer by 3:00pm"), but always a few minutes.
            if ($task->scheduled_for !== null && $deadline->isAfter($task->scheduled_for->copy()->subMinutes(15))) {
                $deadline = $task->scheduled_for->copy()->subMinutes(15);
            }

            return $deadline->isBefore(now()->addMinutes(10)) ? now()->addMinutes(10) : $deadline;
        }
        $deadline = $this->businessMinutes(now(), (int) config('marketplace.response_hours', 4) * 60, $task->state);

        // Never after the job itself would start.
        return $task->scheduled_for !== null && $deadline->isAfter($task->scheduled_for) ? $task->scheduled_for->copy()->subMinutes(30) : $deadline;
    }

    /** Business hours: 8am to 6pm, Monday to Friday, in the property's state. */
    public function businessMinutes(Carbon $from, int $minutes, string $state): Carbon
    {
        return BusinessHours::addMinutes($from, $minutes, $state);
    }

    private function businessDays(Carbon $from, int $days, string $state): Carbon
    {
        return BusinessHours::addDays($from, $days, $state);
    }

    private function notifyAgency(HelpTaskOffer $offer): void
    {
        $task = $offer->task;
        $users = $this->agencyPeople($offer->agency_id);
        Notification::send($users, new HelpTaskNotice($task, ($task->urgent ? 'Urgent job: ' : 'New job: ').$task->label().' in '.($task->listing->suburb_name ?? $task->estimate->suburb->name ?? 'your area'), [
            "A private seller asked for your {$task->label()} at your listed price of ".Models\AgencyService::money($offer->price_cents).'.',
            $task->when() ? "When: {$task->when()}." : '',
            'Please accept or decline by '.$offer->expires_at?->copy()->setTimezone((string) config("sale.timezones.{$task->state}", 'Australia/Sydney'))->format('g:ia, D j M').'.',
        ], url('/agency/help/jobs'), 'See the job'));
    }

    /**
     * Principals, admins and agents who do Get Help work.
     *
     * @return Collection<int, User>
     */
    public function agencyPeople(int $agencyId): Collection
    {
        $agents = AgentProfile::acrossAgencies()->where('agency_id', $agencyId)->where('marketplace', true)->pluck('user_id');
        $leads = DB::table('agency_user')->where('agency_id', $agencyId)->where('status', 'active')->whereIn('role', [AgencyRole::Principal->value, AgencyRole::Admin->value])->pluck('user_id');

        return User::query()->whereIn('id', $agents->merge($leads)->unique())->get();
    }

    /** @param list<string> $lines */
    private function tellSeller(HelpTask $task, string $subject, array $lines, string $button = 'Open'): void
    {
        $task->seller->notify(new HelpTaskNotice($task, $subject, array_values(array_filter($lines)), url('/get-help/tasks/'.$task->id), $button));
    }

    /** @param list<string> $lines */
    private function tellAgency(HelpTask $task, string $subject, array $lines): void
    {
        if ($task->agency_id !== null) {
            Notification::send($this->agencyPeople($task->agency_id), new HelpTaskNotice($task, $subject, $lines, url('/agency/help/jobs/'.$task->id), 'See the job'));
        }
    }

    /**
     * @return array{0: Suburb|null, 1: string, 2: string, 3: Listing|null}
     */
    private function property(Listing|PriceEstimate $property): array
    {
        if ($property instanceof Listing) {
            $suburb = $property->suburb_id !== null ? Suburb::query()->find($property->suburb_id)
                : Suburb::query()->whereRaw('lower(name) = ?', [mb_strtolower($property->suburb_name)])->where('postcode', $property->postcode)->first();

            return [$suburb, $property->displayAddress(), strtoupper($property->state), $property];
        }
        $suburb = $property->suburb;

        return [$suburb, $property->address_label, strtoupper((string) ($suburb->state ?? 'NSW')), null];
    }
}
