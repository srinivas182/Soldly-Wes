<?php

namespace App\Domain\Syndication\Jobs;

use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Models\Listing;
use App\Domain\Syndication\Connectors\ConnectorRegistry;
use App\Domain\Syndication\Connectors\DeliveryResult;
use App\Domain\Syndication\Connectors\ListingLoopConnector;
use App\Domain\Syndication\Connectors\PortalUnavailable;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Notifications\PortalSendFailed;
use App\Domain\Syndication\PortalAccounts;
use App\Domain\Syndication\Reaxml\PortalChecks;
use App\Support\Brand;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Sends one listing to one portal (or removes it), records the delivery and updates the live
 * status. A failure on the portal's side is retried with increasing gaps; after the last try the
 * listing shows "Needs a fix" and the agency is emailed.
 */
class SendToPortal implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public int $tries = 5;

    public function __construct(public readonly int $stateId)
    {
        $this->tries = (int) config('syndication.tries', 5);
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return array_values(array_map('intval', (array) config('syndication.backoff', [60, 300, 900, 3600])));
    }

    public function uniqueId(): string
    {
        return (string) $this->stateId;
    }

    public function handle(ConnectorRegistry $connectors, PortalChecks $checks, PortalAccounts $accounts): void
    {
        $state = ListingPortalState::query()->with('portal')->find($this->stateId);
        $listing = $state !== null ? Listing::acrossAgencies()->find($state->listing_id) : null;
        $portal = $state?->portal;
        if ($state === null || $listing === null || $portal === null || $state->status !== PortalListingStatus::Queued) {
            return;
        }

        // Checks apply to listings going up; withdrawals always go through.
        $problems = $checks->for($listing, $portal);
        $removing = ! in_array($listing->status->value, ['active', 'under_offer', 'sold', 'leased'], true);
        if ($portal->connector === 'listingloop') {
            // Listing Loop is the other way round: off-market and pre-market go up, live comes off (Sprint 13.5).
            $removing = ! ListingLoopConnector::eligible($listing);
        }
        if (! $removing && PortalChecks::blocks($problems)) {
            $state->forceFill(['problems' => $problems])->save();

            return; // stays queued; sent as soon as the problem is fixed (the change queues it again)
        }
        $account = $accounts->for($listing, $portal);
        $connector = $connectors->for($portal, $account);
        if ($account === null || ! $connector->configured()) {
            $state->forceFill(['problems' => $problems, 'last_error' => $account === null ? null : "Waiting for {$portal->name} access for ".Brand::name().'.'])->save();

            return;
        }

        // Sent under Soldly's account for an agency's listing (Sprint 31.1): its launch fee applies.
        $via = $listing->agency_id !== null && $account->agency_id !== $listing->agency_id ? 'soldly' : null;
        $state->forceFill(['status' => PortalListingStatus::Sending, 'attempts' => $state->attempts + 1, 'last_sent_at' => now(), 'via' => $via])->save();
        $started = microtime(true);
        try {
            $result = $connector->send($listing, $portal, $account, $state);
        } catch (PortalUnavailable $e) {
            $state->forceFill(['status' => PortalListingStatus::Queued, 'last_error' => $e->getMessage()])->save();
            $this->record($state, $removing ? 'remove' : 'send', 'failed', $e->getMessage(), null, null, $started);
            throw $e; // retried with backoff
        }

        self::apply($state, $result, $problems);
        $this->record($state, $removing ? 'remove' : 'send', $result->status->value, $result->message, $result->responseCode, $result->reportRef, $started);
        $account->forceFill(['last_synced_at' => now(), 'last_error' => $result->status === PortalListingStatus::Rejected ? $result->message : null])->save();
    }

    /**
     * @param  list<array{key: string, message: string, fix: string|null, blocks: bool}>  $problems
     */
    public static function apply(ListingPortalState $state, DeliveryResult $result, array $problems = []): void
    {
        $state->forceFill([
            'status' => $result->status,
            'last_error' => $result->status === PortalListingStatus::Rejected ? $result->message : null,
            'ad_url' => $result->adUrl ?? $state->ad_url,
            'external_id' => $result->externalId ?? $state->external_id,
            'report_ref' => $result->reportRef,
            'last_live_at' => $result->status === PortalListingStatus::Live ? now() : $state->last_live_at,
            'problems' => array_values(array_filter($problems, fn (array $p) => ! $p['blocks'])),
        ])->save();
    }

    public function failed(Throwable $e): void
    {
        $state = ListingPortalState::query()->with('portal')->find($this->stateId);
        if ($state === null) {
            return;
        }
        $state->forceFill(['status' => PortalListingStatus::Rejected, 'last_error' => "Could not reach {$state->portal?->name} after several tries. We will try again on the next change, or you can send it again."])->save();
        $listing = Listing::acrossAgencies()->find($state->listing_id);
        if ($listing === null) {
            return;
        }
        $agencyId = PortalAccounts::agencyIdFor($listing);
        $agency = $agencyId !== null ? Agency::query()->find($agencyId) : null;
        if ($agency !== null) {
            Notification::send($agency->principals(), new PortalSendFailed($listing, (string) $state->portal?->name));
        }
    }

    private function record(ListingPortalState $state, string $action, string $outcome, ?string $message, ?int $code, ?string $reference, float $started): void
    {
        DB::table('portal_deliveries')->insert([
            'listing_id' => $state->listing_id,
            'portal_id' => $state->portal_id,
            'action' => $action,
            'outcome' => $outcome,
            'message' => $message,
            'response_code' => $code,
            'reference' => $reference,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'created_at' => now(),
        ]);
    }
}
