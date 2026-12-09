<?php

namespace App\Domain\Api\V2;

use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Agency\Models\Office;
use App\Domain\Api\ApiListings;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Tenancy\AgencyScope;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * What partners see in Listings API v2 (Sprint 13.2). Listings are v1's buyer view plus
 * inspection times, the agents and where the listing is live; sold results follow the seller's
 * price disclosure and the vendor's just-sold consent for the street address.
 */
class ApiV2
{
    public function __construct(private readonly ApiListings $listings) {}

    /**
     * @param  list<string>  $scopes
     * @return array<string, mixed>
     */
    public function listing(Listing $listing, array $scopes): array
    {
        $body = $this->listings->present($listing, $scopes);
        if (! isset($body['address'])) {
            return $body; // gone from the market: the status is all partners need
        }
        if ($listing->status === ListingStatus::Sold && $listing->just_sold_consent !== true && is_array($body['address'])) {
            // The street of a sold home is shown only when the vendor agreed (Sprint 12.5).
            $body['address'] = [...$body['address'], 'display' => $listing->suburb_name.' '.$listing->state.' '.$listing->postcode, 'street_shown' => false,
                'unit_number' => null, 'street_number' => null, 'street_name' => null, 'latitude' => null, 'longitude' => null];
        }
        $body['inspections'] = $listing->inspections()->whereNull('cancelled_at')->where('ends_at', '>', now())->orderBy('starts_at')->limit(10)->get()
            ->map(fn (Inspection $i) => $this->inspection($i, false))->values()->all();
        $agent = $listing->lead_agent_id !== null ? AgentProfile::query()->withoutGlobalScope(AgencyScope::class)->where('user_id', $listing->lead_agent_id)->where('agency_id', $listing->agency_id)->first() : null;
        $body['agents'] = $agent !== null ? [$this->agent($agent)] : [];
        $body['portals'] = ListingPortalState::query()->with('portal')->where('listing_id', $listing->id)->where('status', PortalListingStatus::Live)->get()
            ->map(fn (ListingPortalState $s) => ['portal' => $s->portal->key ?? null, 'name' => $s->portal->name ?? null, 'ad_url' => $s->ad_url])->values()->all();

        return $body;
    }

    /**
     * @return array<string, mixed>
     */
    public function enquiry(Enquiry $enquiry): array
    {
        return [
            'id' => (string) $enquiry->id,
            'listing_id' => $enquiry->listing?->public_id,
            'status' => $enquiry->status->value,
            'source' => $enquiry->source->value,
            'source_name' => $enquiry->source_detail ?? $enquiry->source->label(),
            'name' => $enquiry->name,
            'email' => $enquiry->email,
            'phone' => $enquiry->phone,
            'message' => $enquiry->message,
            'wants_documents' => (bool) ($enquiry->meta['documents'] ?? false),
            'received_at' => $enquiry->received_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function inspection(Inspection $inspection, bool $withListing = true): array
    {
        return array_filter([
            'id' => (string) $inspection->id,
            'listing_id' => $withListing ? $inspection->listing?->public_id : null,
            'type' => $inspection->type instanceof \BackedEnum ? $inspection->type->value : (string) $inspection->type,
            'starts_at' => $inspection->starts_at->toIso8601String(),
            'ends_at' => $inspection->ends_at->toIso8601String(),
            'cancelled' => $inspection->cancelled_at !== null,
            'registration_required' => (bool) $inspection->registration_required,
            'places_left' => $inspection->placesLeft(),
        ], fn ($v, $k) => $k !== 'listing_id' || $withListing, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @return array<string, mixed>
     */
    public function booking(InspectionBooking $booking): array
    {
        return [
            'id' => (string) $booking->id,
            'inspection_id' => (string) $booking->inspection_id,
            'status' => $booking->status,
            'people' => $booking->people,
            'name' => $booking->contact?->name,
            'email' => $booking->contact?->email,
            'created_at' => $booking->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function agent(AgentProfile $profile): array
    {
        /** @var User|null $user */
        $user = User::query()->whereKey($profile->user_id)->first();

        return [
            'id' => $profile->slug,
            'name' => $user->name ?? '',
            'title' => $profile->title,
            'phone' => $profile->phone,
            'bio' => $profile->bio,
            'photo_url' => $profile->photo_path !== null ? url(Storage::disk('public')->url($profile->photo_path)) : null,
            'licence_number' => $profile->licence_number,
            'office_id' => $profile->office_id !== null ? (string) $profile->office_id : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function office(Office $office): array
    {
        return ['id' => (string) $office->id, 'name' => $office->name, 'street_address' => $office->street_address, 'suburb' => $office->suburb->name ?? null,
            'phone' => $office->phone, 'email' => $office->email, 'head_office' => (bool) $office->is_head_office];
    }

    /**
     * Only the fields the partner asked for (?fields=id,price,address).
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public static function only(array $body, ?string $fields): array
    {
        if ($fields === null || trim($fields) === '') {
            return $body;
        }
        $keep = array_map('trim', explode(',', $fields));

        return array_intersect_key($body, array_flip([...$keep, 'id']));
    }
}
