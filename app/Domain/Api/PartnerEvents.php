<?php

namespace App\Domain\Api;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;

/**
 * Turns SoldSolo's internal listing events (the outbox) into the events partners see. Partners
 * hear about a listing from the moment it is published; drafts and approvals stay private.
 */
class PartnerEvents
{
    public const TYPES = ['listing.published', 'listing.updated', 'listing.under_offer', 'listing.sold', 'listing.withdrawn'];

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function map(string $eventType, array $payload, Listing $listing): ?string
    {
        if ($eventType === 'listing.status_changed') {
            return match ((string) ($payload['to'] ?? '')) {
                'active' => ($payload['from'] ?? null) === 'under_offer' ? 'listing.updated' : 'listing.published',
                'under_offer' => 'listing.under_offer',
                'sold', 'leased' => 'listing.sold',
                'withdrawn', 'off_market', 'archived' => in_array($payload['from'] ?? null, ['active', 'under_offer'], true) ? 'listing.withdrawn' : null,
                default => null,
            };
        }
        // Edits count once the listing has been published (the partner re-reads the listing and
        // gets its current state, or 410 if it has since gone).
        $published = $listing->listed_at !== null && ! in_array($listing->status, [ListingStatus::Draft, ListingStatus::PendingApproval], true);
        if (in_array($eventType, ['listing.updated', 'listing.media_changed'], true) && $published) {
            return 'listing.updated';
        }
        if ($eventType === 'listing.deleted' && $published) {
            return 'listing.withdrawn';
        }

        return null;
    }
}
