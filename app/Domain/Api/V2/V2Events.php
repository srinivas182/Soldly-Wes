<?php

namespace App\Domain\Api\V2;

use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Api\PartnerEvents;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;

/**
 * The events partners get in API v2 (Sprint 13.2), worked out from outbox events, with the
 * scope each one needs. v1 clients keep v1's listing events and payloads (PartnerEvents).
 */
final class V2Events
{
    /** Event type => the scope a partner needs to receive it. */
    public const TYPES = [
        'listing.published' => 'listings:read', 'listing.updated' => 'listings:read', 'listing.price_changed' => 'listings:read',
        'listing.under_offer' => 'listings:read', 'listing.sold' => 'listings:read', 'listing.withdrawn' => 'listings:read',
        'enquiry.received' => 'enquiries:read',
        'inspection.scheduled' => 'inspections:read', 'inspection.updated' => 'inspections:read', 'inspection.cancelled' => 'inspections:read',
        'inspection.booked' => 'inspections:book', 'inspection.booking_cancelled' => 'inspections:book',
        'agent.updated' => 'agency:read',
    ];

    public const AGGREGATES = ['listing', 'enquiry', 'inspection', 'agent'];

    private const PRICE_FIELDS = ['price_min', 'price_max', 'price_display', 'price_mode', 'show_price', 'rent_per_week', 'sale_method'];

    /**
     * @param  array<string, mixed>  $payload
     * @return array{type: string, resource: string, id: string, listing: Listing|null, model: Listing|Enquiry|Inspection|InspectionBooking|AgentProfile}|null
     */
    public static function describe(string $aggregate, int $id, string $event, array $payload): ?array
    {
        switch ($aggregate) {
            case 'listing':
                $listing = Listing::acrossAgencies()->withTrashed()->whereKey($id)->first();
                $type = $listing !== null ? PartnerEvents::map($event, $payload, $listing) : null;
                if ($listing === null || $type === null) {
                    return null;
                }
                if ($type === 'listing.updated' && $event === 'listing.updated' && array_intersect((array) ($payload['fields'] ?? []), self::PRICE_FIELDS) !== []) {
                    $type = 'listing.price_changed';
                }

                return ['type' => $type, 'resource' => 'listing', 'id' => $listing->public_id, 'listing' => $listing, 'model' => $listing];
            case 'enquiry':
                $enquiry = $event === 'enquiry.received' ? Enquiry::acrossAgencies()->whereKey($id)->first() : null;
                $listing = $enquiry?->listing_id !== null ? Listing::acrossAgencies()->whereKey($enquiry->listing_id)->first() : null;

                return $enquiry !== null && $listing !== null ? ['type' => 'enquiry.received', 'resource' => 'enquiry', 'id' => (string) $enquiry->id, 'listing' => $listing, 'model' => $enquiry] : null;
            case 'inspection':
                $inspection = Inspection::query()->whereKey($id)->first();
                $listing = $inspection !== null ? Listing::acrossAgencies()->whereKey($inspection->listing_id)->first() : null;
                if ($inspection === null || $listing === null) {
                    return null;
                }
                if (in_array($event, ['inspection.booked', 'inspection.booking_cancelled'], true)) {
                    $booking = InspectionBooking::query()->whereKey((int) ($payload['booking_id'] ?? 0))->first();

                    return $booking !== null ? ['type' => $event, 'resource' => 'booking', 'id' => (string) $booking->id, 'listing' => $listing, 'model' => $booking] : null;
                }
                $type = $event === 'inspection.changed' ? match ($payload['action'] ?? null) {
                    'scheduled' => 'inspection.scheduled',
                    'cancelled' => 'inspection.cancelled',
                    'moved', 'running_late' => 'inspection.updated',
                    default => null,
                } : null;

                return $type !== null ? ['type' => $type, 'resource' => 'inspection', 'id' => (string) $inspection->id, 'listing' => $listing, 'model' => $inspection] : null;
            case 'agent':
                $profile = AgentProfile::query()->withoutGlobalScopes()->whereKey($id)->first();

                return $profile !== null && $event === 'agent.updated' ? ['type' => 'agent.updated', 'resource' => 'agent', 'id' => $profile->slug, 'listing' => null, 'model' => $profile] : null;
        }

        return null;
    }

    /**
     * The event's data as this partner may see it.
     *
     * @param  array{type: string, resource: string, id: string, listing: Listing|null, model: Listing|Enquiry|Inspection|InspectionBooking|AgentProfile}  $event
     * @return array<string, mixed>
     */
    public static function data(array $event, ApiClient $client, ApiV2 $v2): array
    {
        $model = $event['model'];

        return match (true) {
            $model instanceof Listing => ['listing' => $v2->listing($model, $client->scopes)],
            $model instanceof Enquiry => ['enquiry' => $v2->enquiry($model)],
            $model instanceof Inspection => ['inspection' => $v2->inspection($model)],
            $model instanceof InspectionBooking => ['booking' => $v2->booking($model), 'inspection' => $model->inspection !== null ? $v2->inspection($model->inspection) : null],
            default => ['agent' => $v2->agent($model)],
        };
    }

    /**
     * @param  list<string>  $scopes
     */
    public static function allowed(string $type, array $scopes): bool
    {
        return isset(self::TYPES[$type]) && in_array(self::TYPES[$type], $scopes, true);
    }
}
