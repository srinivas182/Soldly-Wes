<?php

namespace App\Domain\Listing\Review;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Authorities\Models\ListingAuthority;
use App\Domain\Compliance\ComplianceChecklist;
use App\Domain\Compliance\Contracts\ContractBundles;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Live\SendLiveText;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Review\Notifications\ListingHeldForContract;
use App\Domain\Listing\Review\Notifications\ListingReviewed;
use App\Domain\Listing\Review\Notifications\ListingSubmitted;
use App\Domain\Messaging\SmsRules;
use App\Domain\Network\NetworkMembers;
use App\Domain\Seller\Portals\PortalExtras;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Syndication\PortalSelection;
use App\Domain\Trust\DuplicateListings;
use App\Domain\Voice\PrivateLines;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The approval queue. A paid listing is submitted (automatically after payment, or by the
 * seller after changes), checked automatically, and approved or sent back by the agency that
 * runs the storefront, or by the SoldSolo team for SoldSolo's own storefront. Target: one
 * business day, with a reminder to the approver when it is missed.
 */
class ListingApprovals
{
    public function __construct(private readonly ListingChecks $checks, private readonly AuditLogger $audit, private readonly ComplianceChecklist $compliance) {}

    /** One business day from now (weekends skipped), in Sydney time. */
    public static function dueFrom(Carbon $from): Carbon
    {
        return $from->copy()->timezone('Australia/Sydney')->addWeekdays(1)->utc();
    }

    /**
     * @throws ValidationException
     */
    public function submit(Listing $listing, ?User $by): ListingReview
    {
        // A private seller's listing needs a package; an agency's own listing doesn't (Sprint 48.25).
        if ($listing->seller_package_id === null && ($listing->seller_id !== null || $listing->agency_id === null)) {
            throw ValidationException::withMessages(['listing' => 'Choose a package before submitting your listing.']);
        }
        if (! in_array($listing->status, [ListingStatus::Draft, ListingStatus::Withdrawn], true)) {
            throw ValidationException::withMessages(['listing' => 'This listing is already '.strtolower($listing->status->label()).'.']);
        }
        app(NetworkMembers::class)->assertCanPublish($listing); // paused network agents (Sprint 18.1)

        $review = DB::transaction(function () use ($listing, $by): ListingReview {
            ListingReview::query()->where('listing_id', $listing->id)->pending()->update(['status' => ReviewStatus::Withdrawn->value]);
            if ($listing->status === ListingStatus::Withdrawn) {
                $listing->moveTo(ListingStatus::Draft);
            }
            $listing->moveTo(ListingStatus::PendingApproval);

            $review = ListingReview::query()->create([
                'listing_id' => $listing->id,
                'agency_id' => $listing->agency_id,
                'status' => ReviewStatus::Pending,
                'checks' => $this->checks->run($listing),
                'submitted_by' => $by?->id,
                'submitted_at' => now(),
                'due_at' => self::dueFrom(now()),
                // Sprint 71.3: the extra portals the seller chose and the prices they were shown, for HQ to confirm.
                'extra_portals' => app(PortalExtras::class)->applies($listing) ? app(PortalExtras::class)->snapshot($listing) : null,
            ]);
            $this->audit->log('listing.submitted', $listing, [], ['review' => $review->id], $by);

            return $review;
        });
        app(DuplicateListings::class)->check($listing); // the same home listed by someone else goes to the trust team (Sprint 17.5)

        $this->notifyApprovers($review, overdue: false);

        return $review;
    }

    /**
     * @param  array{headline?: string|null, description?: string|null, price_display?: string|null}  $edits
     * @param  list<string>  $portals  ticked by the approver; empty means the default portals
     * @param  array<string, int|string|null>  $extraPrices  HQ's price in cents for each extra portal a private seller chose (Sprint 71.3)
     */
    public function approve(ListingReview $review, User $by, array $edits = [], ?int $contactAgentId = null, array $portals = [], ?string $complianceOverride = null, array $extraPrices = []): void
    {
        // Sprint 71.3: a private seller's listing goes live on the included portals; the extras wait for HQ's price
        // (checked here, before anything changes) and the seller's payment.
        $extras = app(PortalExtras::class);
        $privateListing = $extras->applies($review->listing);
        $confirmed = $privateListing ? $extras->confirm($review, $extraPrices) : [];
        if ($privateListing && $portals === []) {
            $portals = array_map(fn ($p) => $p->key, $extras->included($review->listing));
        }
        $this->assertPending($review);
        $listing = $review->listing;
        app(NetworkMembers::class)->assertCanPublish($listing); // paused network agents (Sprint 18.1)

        // A listing made from an online authority waits until it is signed and (NSW) its cooling-off has ended (Sprint 11.4).
        $authority = ListingAuthority::query()->where('listing_id', $listing->id)->where('status', '!=', 'cancelled')->latest('id')->first();
        if ($authority !== null && $authority->holdsListingBack()) {
            throw ValidationException::withMessages(['authority' => $authority->status !== 'signed'
                ? 'This listing can\'t go live until every owner has signed the listing authority.'
                : 'The owners can still cancel the agency agreement until '.$authority->cooling_off_ends_at?->copy()->setTimezone('Australia/Sydney')->format('g:ia l j F').' (NSW cooling-off). It can go live after that.']);
        }
        // NSW and ACT: the required documents must be ready before the listing is advertised.
        $blocking = $this->compliance->blocking($listing, 'live');
        // Waiting only for a contract bundle that's been ordered (Sprint 17.1): approved now, live when it arrives.
        if ($blocking !== [] && blank($complianceOverride) && app(ContractBundles::class)->coversBlocking($listing, $blocking)) {
            $this->holdForContract($review, $by, $edits, $contactAgentId, $portals);
            if ($privateListing && $confirmed !== []) {
                $extras->raise($review->refresh(), $confirmed, $by); // priced now; sent once paid and live
            }

            return;
        }
        if ($blocking !== [] && blank($complianceOverride)) {
            throw ValidationException::withMessages(['compliance' => 'This listing can\'t go live yet. '.ComplianceChecklist::describe($blocking)]);
        }
        if ($blocking !== []) {
            $this->compliance->overrideGate($listing, 'live', $by, (string) $complianceOverride);
        }

        if ($contactAgentId !== null && ($listing->agency_id === null || ! $this->isAgent($listing->agency_id, $contactAgentId))) {
            throw ValidationException::withMessages(['contact_agent_id' => 'Choose someone from the agency team.']);
        }

        DB::transaction(function () use ($review, $by, $edits, $contactAgentId, $portals, $listing): void {
            $listing->fill(array_filter($edits, fn ($v) => $v !== null));
            if ($contactAgentId !== null) {
                $listing->lead_agent_id = $contactAgentId;
            }
            $listing->moveTo(ListingStatus::Active);
            app(PortalSelection::class)->ensure($listing, $portals);

            $review->forceFill([
                'status' => ReviewStatus::Approved,
                'contact_agent_id' => $contactAgentId,
                'portals' => $portals,
                'reviewed_by' => $by->id,
                'reviewed_at' => now(),
            ])->save();
            $this->audit->log('listing.approved', $listing, [], ['review' => $review->id, 'edited' => array_keys(array_filter($edits, fn ($v) => $v !== null))], $by);
        });

        if ($privateListing && $confirmed !== []) {
            $extras->raise($review->refresh(), $confirmed, $by);
        }

        $this->notifySeller($review);
        if ($listing->seller_id !== null && $listing->status === ListingStatus::Active) {
            SendLiveText::dispatch($listing->id)->delay(SmsRules::nextSendTime()); // Sprint 71.4: the text that goes with the email
            try {
                app(PrivateLines::class)->setUp($listing, $by); // Sprint 71.5: the private number, if the seller agreed
            } catch (Throwable $e) {
                report($e); // the listing is live either way; the seller can turn the number on from the phone line page
            }
        }
    }

    /**
     * @param  array<string, mixed>  $edits
     * @param  list<string>  $portals
     */
    private function holdForContract(ListingReview $review, User $by, array $edits, ?int $contactAgentId, array $portals): void
    {
        $listing = $review->listing;
        if ($contactAgentId !== null && ($listing->agency_id === null || ! $this->isAgent($listing->agency_id, $contactAgentId))) {
            throw ValidationException::withMessages(['contact_agent_id' => 'Choose someone from the agency team.']);
        }
        DB::transaction(function () use ($review, $by, $edits, $contactAgentId, $portals, $listing): void {
            $listing->fill(array_filter($edits, fn ($v) => $v !== null))->save();
            $review->forceFill(['contact_agent_id' => $contactAgentId, 'portals' => $portals, 'held_for_contract_at' => now(), 'held_by' => $by->id])->save();
            $this->audit->log('listing.approved_waiting_for_contract', $listing, [], ['review' => $review->id], $by);
        });
        $listing->seller?->notify(new ListingHeldForContract($listing));
    }

    public function sendBack(ListingReview $review, User $by, string $reason): void
    {
        $this->assertPending($review);
        $listing = $review->listing;

        DB::transaction(function () use ($review, $by, $reason, $listing): void {
            $listing->moveTo(ListingStatus::Draft);
            $review->forceFill([
                'status' => ReviewStatus::ChangesRequested,
                'reason' => $reason,
                'reviewed_by' => $by->id,
                'reviewed_at' => now(),
            ])->save();
            $this->audit->log('listing.sent_back', $listing, [], ['review' => $review->id], $by);
        });

        $this->notifySeller($review);
    }

    /** Remind approvers about reviews past their one-business-day target. Returns how many. */
    public function remindOverdue(): int
    {
        $count = 0;
        ListingReview::query()->pending()->whereNull('reminded_at')->where('due_at', '<=', now())->with('listing')
            ->each(function (ListingReview $review) use (&$count): void {
                $review->forceFill(['reminded_at' => now()])->save();
                $this->notifyApprovers($review, overdue: true);
                $count++;
            });

        return $count;
    }

    private function assertPending(ListingReview $review): void
    {
        if ($review->status !== ReviewStatus::Pending) {
            throw ValidationException::withMessages(['review' => 'This listing has already been reviewed.']);
        }
    }

    private function isAgent(int $agencyId, int $userId): bool
    {
        return AgencyMembership::query()->where('agency_id', $agencyId)->where('user_id', $userId)->where('status', MembershipStatus::Active->value)->exists();
    }

    private function notifyApprovers(ListingReview $review, bool $overdue): void
    {
        $notification = new ListingSubmitted($review->loadMissing('listing'), $overdue);

        if ($review->agency_id === null) {
            Notification::route('mail', (string) config('soldly.contact.enquiries_email'))->notify($notification);

            return;
        }

        $approvers = User::query()->whereIn('id', AgencyMembership::query()
            ->where('agency_id', $review->agency_id)
            ->where('status', MembershipStatus::Active->value)
            ->whereIn('role', [AgencyRole::Principal->value, AgencyRole::Admin->value])
            ->select('user_id'))->get();
        Notification::send($approvers, $notification);
    }

    private function notifySeller(ListingReview $review): void
    {
        // The seller hears the outcome; for the agency's own listing, the agent who leads it (Sprint 48.25).
        $listing = $review->listing;
        $to = $listing->seller ?? ($listing->agency_id !== null ? $listing->leadAgent : null);
        $to?->notify(new ListingReviewed($review));
    }
}
