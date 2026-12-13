<?php

namespace App\Domain\Marketplace;

use App\Domain\Billing\Models\Order;
use App\Domain\Esign\Models\Envelope;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketplace\Models\HelpTask;
use App\Domain\Marketplace\Models\HelpTaskMessage;
use App\Domain\Marketplace\Models\HelpTaskOffer;
use App\Domain\Marketplace\Notifications\HelpTaskNotice;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Outbox\Outbox;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Doing a Get Help job (Sprint 10.3): messages between the seller and the agency, the task
 * checklist, proof that the work was done, disputes the SoldSolo team settles, and signboard jobs
 * booked automatically from the signboard add-on.
 */
class HelpWork
{
    public function __construct(
        private readonly HelpBookings $bookings,
        private readonly HelpPayments $payments,
        private readonly MarketplaceRanking $ranking,
        private readonly AuditLogger $audit,
        private readonly Outbox $outbox,
    ) {}

    public function message(HelpTask $task, User $by, string $side, string $body): HelpTaskMessage
    {
        if (! in_array($task->status, [...HelpTask::ACTIVE, 'approve'], true)) {
            throw ValidationException::withMessages(['body' => 'Messages are open while the job is on.']);
        }
        $message = $task->messages()->create(['user_id' => $by->id, 'side' => $side, 'body' => trim($body)]);
        $lines = [Str::limit(trim($body), 500)];
        if ($side === 'seller') {
            Notification::send($this->bookings->agencyPeople((int) $task->agency_id), new HelpTaskNotice($task, "Message from the seller: {$task->label()}", $lines, url('/agency/help/jobs/'.$task->id), 'Reply'));
        } else {
            $task->seller->notify(new HelpTaskNotice($task, "Message from {$task->agency?->name}", $lines, url('/get-help/tasks/'.$task->id), 'Reply'));
        }

        return $message;
    }

    /**
     * @param  list<int>  $done  indexes of the ticked items
     */
    public function checklist(HelpTask $task, array $done): void
    {
        $items = (array) config("marketplace.checklists.{$task->task_type}", []);
        $state = [];
        foreach ($items as $i => $item) {
            $state[(string) $i] = in_array($i, $done, true);
        }
        $task->forceFill(['checklist' => $state])->save();
    }

    /**
     * The proof the agency gives for each kind of task.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function proof(HelpTask $task, array $input, ?UploadedFile $photo): array
    {
        return match ($task->task_type) {
            'host_open_home', 'host_private' => ['groups' => (int) ($input['groups'] ?? 0), 'feedback' => (string) ($input['feedback'] ?? '')],
            'negotiate' => $this->contractProof($task),
            'price_review' => [
                'low' => (int) ($input['low'] ?? 0),
                'high' => (int) ($input['high'] ?? 0),
                'review' => (string) ($input['review'] ?? ''),
                'comparables' => array_values(array_map(fn ($c) => ['address' => (string) ($c['address'] ?? ''), 'price' => (int) ($c['price'] ?? 0), 'sold' => (string) ($c['sold'] ?? '')], (array) ($input['comparables'] ?? []))),
            ],
            'signboard' => ['photo' => $this->photo($task, $photo), 'stage' => $task->stage ?? 'install'],
            default => [],
        };
    }

    /** A photo of the board (or other proof), kept privately. */
    private function photo(HelpTask $task, ?UploadedFile $photo): string
    {
        if ($photo === null) {
            throw ValidationException::withMessages(['photo' => 'Add a photo of the board.']);
        }
        $disk = (string) config('compliance.vault.disk', 'local');

        return (string) $photo->storeAs('help-tasks/'.$task->id, ($task->stage ?? 'install').'-'.Str::random(8).'.'.$photo->extension(), $disk);
    }

    /**
     * @return array<string, mixed>
     */
    private function contractProof(HelpTask $task): array
    {
        $envelope = Envelope::query()->where('listing_id', $task->listing_id)->where('kind', 'contract')->where('status', 'completed')
            ->where('completed_at', '>=', $task->booked_at ?? $task->created_at)->latest('completed_at')->first();
        if ($envelope === null) {
            throw ValidationException::withMessages(['job' => 'The signed contract isn\'t on '.Brand::name().' yet. Send it for signing from the legal page first.']);
        }

        return ['envelope_id' => $envelope->id, 'signed_at' => $envelope->completed_at?->toIso8601String()];
    }

    /** The seller says something is wrong before confirming: the charge waits for the SoldSolo team. */
    public function dispute(HelpTask $task, User $seller, string $reason): void
    {
        if ($task->status !== 'done') {
            throw ValidationException::withMessages(['reason' => 'You can only raise a problem after the agency marks the job done, and before you confirm.']);
        }
        $task->forceFill(['status' => 'disputed', 'disputed_at' => now(), 'dispute_reason' => trim($reason)])->save();
        $this->audit->log('help_task.disputed', $task, [], ['reason' => trim($reason)], $seller);
        $this->outbox->record('help_task', $task->id, 'help_task.disputed', [], $task->agency_id);
        Notification::send($this->bookings->agencyPeople((int) $task->agency_id), new HelpTaskNotice($task, "The seller raised a problem: {$task->label()}", [
            'The seller said: '.trim($reason), 'The '.Brand::name().' team will look at it within one business day. You can reply in the job\'s messages.',
        ], url('/agency/help/jobs/'.$task->id), 'See the job'));
    }

    /**
     * The SoldSolo team settles a dispute: charge in full, charge part, or cancel with no charge.
     */
    public function resolve(HelpTask $task, User $admin, string $outcome, ?int $amountCents, string $note): void
    {
        if ($task->status !== 'disputed') {
            throw ValidationException::withMessages(['outcome' => 'This job is not in dispute.']);
        }
        $old = ['status' => $task->status];
        if ($outcome === 'cancel') {
            $task->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => 'soldly', 'cancel_reason' => $note])->save();
        } else {
            $amount = $outcome === 'part' ? max(0, min((int) $amountCents, $task->price_cents)) : $task->price_cents;
            if (! $task->assisted && $amount > 0) {
                try {
                    $this->payments->charge($task, $amount, 'resolved');
                } catch (Throwable $e) {
                    throw ValidationException::withMessages(['outcome' => 'The card didn\'t go through: '.$e->getMessage()]);
                }
            }
            $task->forceFill(['status' => 'confirmed', 'confirmed_at' => now(), 'price_cents' => $outcome === 'part' ? $amount : $task->price_cents])->save();
        }
        $task->forceFill(['resolved_at' => now(), 'resolved_by' => $admin->id, 'resolution' => $outcome.': '.$note])->save();
        if ($task->agency_id !== null) {
            app(AgencyStats::class)->forget($task->agency_id);
        }
        $this->audit->log('help_task.resolved', $task, $old, ['outcome' => $outcome, 'amount' => $amountCents, 'note' => $note], $admin);
        $this->outbox->record('help_task', $task->id, 'help_task.resolved', ['outcome' => $outcome], $task->agency_id);
        $what = match ($outcome) {
            'cancel' => 'The job is cancelled and nothing is charged.',
            'part' => 'Part of the price is charged: '.Models\AgencyService::money($task->price_cents).'.',
            default => 'The job is confirmed at the full price.',
        };
        $task->seller->notify(new HelpTaskNotice($task, "We've looked at your {$task->label()}", [$what, $note], url('/get-help/tasks/'.$task->id)));
        Notification::send($this->bookings->agencyPeople((int) $task->agency_id), new HelpTaskNotice($task, ''.Brand::name()." settled: {$task->label()}", [$what, $note], url('/agency/help/jobs/'.$task->id), 'See the job'));
    }

    /** The signboard add-on was bought: book a local agency (or partner) to put the board up. SoldSolo pays them. */
    public function orderPaid(Order $order): void
    {
        $order->loadMissing('items.package');
        if ($order->listing_id === null || ! $order->items->contains(fn ($i) => $i->is_addon && $i->package?->slug === 'signboard')) {
            return;
        }
        $listing = Listing::acrossAgencies()->find($order->listing_id);
        if ($listing === null || $listing->seller_id === null || HelpTask::query()->where('listing_id', $listing->id)->where('task_type', 'signboard')->exists()) {
            return;
        }
        $suburb = $listing->suburb_id !== null ? Suburb::query()->find($listing->suburb_id) : null;
        $ranked = $suburb !== null ? $this->ranking->rank($suburb, 'signboard', false) : [];
        if ($ranked === []) {
            $this->audit->log('help_task.signboard_unmatched', $listing, [], ['order' => $order->public_id]);

            return;
        }
        $task = DB::transaction(function () use ($listing, $suburb, $ranked): HelpTask {
            $task = HelpTask::query()->create([
                'seller_id' => $listing->seller_id, 'listing_id' => $listing->id, 'suburb_id' => $suburb->id, 'address' => $listing->displayAddress(),
                'state' => strtoupper($listing->state), 'task_type' => 'signboard', 'stage' => 'install', 'price_cents' => $ranked[0]['service']->price_cents,
                'assisted' => true, 'due_by' => now()->addDays(5)->startOfDay(), 'status' => 'requested', 'agreement_accepted_at' => now(),
                'seller_mobile' => $listing->seller?->phone,
            ]);
            foreach ($ranked as $i => $row) {
                HelpTaskOffer::query()->create(['help_task_id' => $task->id, 'agency_id' => $row['marketplace']->agency_id, 'rank' => $i + 1, 'price_cents' => $row['service']->price_cents,
                    'score' => ['total' => $row['score'], 'parts' => $row['parts'], 'distance_km' => round($row['distance'], 1)]]);
            }

            return $task;
        });
        $this->audit->log('help_task.requested', $task, [], ['task' => 'signboard', 'order' => $order->public_id]);
        $this->bookings->startOffering($task);
    }

    /** After the sale (or withdrawal) the same agency takes the board down. */
    public function listingClosed(Listing $listing): void
    {
        $install = HelpTask::query()->where('listing_id', $listing->id)->where('task_type', 'signboard')->where('stage', 'install')->whereIn('status', ['done', 'confirmed'])->first();
        if ($install === null || HelpTask::query()->where('parent_id', $install->id)->exists()) {
            return;
        }
        $removal = $install->replicate(['status', 'done_at', 'done_note', 'proof', 'confirmed_at', 'checklist', 'booked_at', 'accepted_at', 'charged_cents', 'fee_cents']);
        $removal->forceFill(['stage' => 'remove', 'parent_id' => $install->id, 'price_cents' => 0, 'status' => 'booked', 'accepted_at' => now(), 'booked_at' => now(),
            'due_by' => now()->addDays(5)->startOfDay(), 'charged_cents' => 0, 'fee_cents' => 0])->save();
        $this->audit->log('help_task.signboard_removal', $removal, [], ['install' => $install->id]);
        Notification::send($this->bookings->agencyPeople((int) $removal->agency_id), new HelpTaskNotice($removal, "Take down the board: {$removal->address}", [
            'The property is no longer for sale. Please take the board down within five days and add a photo.',
        ], url('/agency/help/jobs/'.$removal->id), 'See the job'));
    }
}
