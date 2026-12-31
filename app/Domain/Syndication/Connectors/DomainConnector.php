<?php

namespace App\Domain\Syndication\Connectors;

use App\Domain\Listing\AccessibilityText;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Syndication\Reaxml\ReaxmlExporter;
use App\Domain\Syndication\SoldlyRoute;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Domain's Listing Management API (also Allhomes and commercialrealestate.com.au): each listing
 * is created or updated by its provider ad id; Domain's processing report says whether it went
 * live and the ad id, or why it was refused. Withdrawn listings are taken off market.
 *
 * Shapes follow Domain's v1 listings API as summarised in docs/integrations/portal-connectors.md
 * and are confirmed in Domain's sandbox before launch.
 */
class DomainConnector implements PortalConnector
{
    public function __construct(private readonly ClientCredentials $tokens, private readonly PublicListings $public) {}

    public function configured(): bool
    {
        return filled(config('syndication.domain.client_id')) && filled(config('syndication.domain.client_secret'));
    }

    public function send(Listing $listing, Portal $portal, AgencyPortalAccount $account, ListingPortalState $state): DeliveryResult
    {
        if (! $listing->status->isPublic()) {
            if ($state->external_id === null) {
                return DeliveryResult::removed();
            }
            $response = $this->call(fn () => Http::withToken($this->token())->timeout(30)->post($this->api("/v1/listings/{$state->external_id}/offmarket")));

            return $response->successful() ? DeliveryResult::removed($response->status()) : DeliveryResult::rejected($this->reason($response), $response->status());
        }

        $type = match ($listing->category) {
            PropertyCategory::Commercial => 'commercial',
            PropertyCategory::Business => 'business',
            default => 'residential',
        };
        $response = $this->call(fn () => Http::withToken($this->token())->timeout(30)->acceptJson()
            ->post($this->api("/v1/listings/{$type}"), $this->payload($listing, $account)));

        if (! $response->successful()) {
            return DeliveryResult::rejected($this->reason($response), $response->status());
        }

        return DeliveryResult::sending((string) $response->json('id'), $response->json('adId') !== null ? (string) $response->json('adId') : $state->external_id, $response->status());
    }

    public function report(Listing $listing, Portal $portal, AgencyPortalAccount $account, ListingPortalState $state): ?DeliveryResult
    {
        $response = $this->call(fn () => Http::withToken($this->token())->timeout(20)->acceptJson()->get($this->api("/v1/listings/processingReports/{$state->report_ref}")));
        if (! $response->successful()) {
            throw new PortalUnavailable('Domain report not available ('.$response->status().').');
        }

        return match ($response->json('status')) {
            'Processed' => DeliveryResult::live(
                $response->json('adId') !== null ? rtrim((string) parse_url((string) $portal->website, PHP_URL_SCHEME).'://'.parse_url((string) $portal->website, PHP_URL_HOST), '/').'/'.$response->json('adId') : null,
                $response->json('adId') !== null ? (string) $response->json('adId') : null,
            ),
            'Failed' => DeliveryResult::rejected(implode(' ', array_map(fn ($e) => (string) ($e['message'] ?? ''), (array) $response->json('errors', []))) ?: 'Domain refused the listing.'),
            default => null,
        };
    }

    /**
     * Domain's listing body, from the same facts REAXML uses. Seller contact details are never
     * sent; hidden addresses and prices are sent hidden.
     *
     * @return array<string, mixed>
     */
    public function payload(Listing $listing, AgencyPortalAccount $account): array
    {
        $rental = $listing->listing_type === ListingType::Rental;
        $storefront = $listing->agency_id !== null ? Storefront::query()->where('agency_id', $listing->agency_id)->first() : Storefront::query()->where('is_house', true)->first();
        $photos = $listing->media()->where('type', MediaType::Photo->value)->orderBy('position')->get()
            ->filter(fn (ListingMedia $m) => isset($m->variant_paths['large']))
            ->map(fn (ListingMedia $m) => ['type' => 'photo', 'url' => $storefront !== null ? $storefront->url($this->public->photoUrl($listing, $m, 'large')) : $this->public->photoUrl($listing, $m, 'large')])
            ->values()->all();
        $hiddenPrice = ! $listing->show_price || $listing->price_mode === 'hidden';

        return array_filter([
            'providerAdId' => ReaxmlExporter::uniqueId($listing),
            'agencyId' => is_numeric($account->portal_agency_id) ? (int) $account->portal_agency_id : $account->portal_agency_id,
            'listingAction' => $rental ? 'rent' : 'sale',
            'underOfferOrContract' => $listing->status === ListingStatus::UnderOffer,
            'propertyDetails' => array_filter([
                'propertyType' => [ReaxmlExporter::CATEGORIES[$listing->property_type] ?? 'Other'],
                'bedrooms' => $listing->bedrooms,
                'bathrooms' => $listing->bathrooms,
                'carspaces' => $listing->car_spaces,
                'landArea' => $listing->land_area !== null ? ['value' => (float) $listing->land_area, 'unit' => 'squareMetres'] : null,
                'displayAddressType' => $listing->display_street_address ? 'fullAddress' : 'suburbOnly',
                'unitNumber' => $listing->unit_number,
                'streetNumber' => $listing->street_number,
                'street' => $listing->street_name,
                'suburb' => $listing->suburb_name,
                'state' => $listing->state,
                'postcode' => $listing->postcode,
                'features' => array_values(array_intersect(array_keys(ReaxmlExporter::FEATURES), $listing->features ?? [])),
            ], fn ($v) => $v !== null && $v !== []),
            'priceDetails' => $rental
                ? ['rentPerWeek' => $listing->rent_per_week, 'displayText' => $this->public->price($listing), 'bond' => $listing->bond]
                : array_filter(['price' => $listing->price_min, 'priceTo' => $listing->price_max, 'canDisplayPrice' => ! $hiddenPrice, 'displayText' => $hiddenPrice ? 'Contact agent' : $this->public->price($listing)], fn ($v) => $v !== null),
            'saleMode' => $listing->sale_method === SaleMethod::Auction ? 'auction' : null,
            'auctionDetails' => $listing->sale_method === SaleMethod::Auction && $listing->auction_at !== null ? ['dateTime' => $listing->auction_at->toIso8601String()] : null,
            'headline' => $listing->headline,
            // Under Soldly's account the ad names the listing's agency, its licence and the agent (Sprint 31.1).
            // Sprint 71.1: with the accessibility sentence, as on realestate.com.au.
            'description' => $listing->agency_id !== null && $listing->agency_id !== $account->agency_id && ($credit = SoldlyRoute::credit($listing)) !== null
                ? AccessibilityText::withDescription($listing)."\n\n".$credit
                : AccessibilityText::withDescription($listing),
            'media' => $photos,
            'dateAvailable' => $listing->available_from?->toDateString(),
            'inspectionDetails' => $this->inspections($listing),
        ], fn ($v) => $v !== null);
    }

    /**
     * Upcoming open homes for Domain's inspection times (Sprint 6.3).
     *
     * @return array{inspections: list<array{openingDateTime: string, closingDateTime: string}>}|null
     */
    private function inspections(Listing $listing): ?array
    {
        $times = Inspection::query()->where('listing_id', $listing->id)->where('type', InspectionType::OpenHome->value)->upcoming()->limit(10)->get();
        if ($times->isEmpty()) {
            return null;
        }

        return ['inspections' => array_values($times->map(fn (Inspection $i) => ['openingDateTime' => $i->starts_at->toIso8601String(), 'closingDateTime' => $i->ends_at->toIso8601String()])->all())];
    }

    /**
     * @param  callable(): Response  $request
     *
     * @throws PortalUnavailable
     */
    private function call(callable $request): Response
    {
        try {
            $response = $request();
        } catch (ConnectionException $e) {
            throw new PortalUnavailable('Domain could not be reached.', 0, $e);
        }
        if ($response->serverError() || $response->status() === 429) {
            throw new PortalUnavailable('Domain is busy ('.$response->status().').');
        }

        return $response;
    }

    private function api(string $path): string
    {
        return rtrim((string) config('syndication.domain.api_url'), '/').$path;
    }

    private function token(): string
    {
        return $this->tokens->token((string) config('syndication.domain.token_url'), (string) config('syndication.domain.client_id'), (string) config('syndication.domain.client_secret'), 'api_listings_write');
    }

    private function reason(Response $response): string
    {
        $errors = $response->json('errors');
        if (is_array($errors)) {
            $messages = [];
            foreach ($errors as $field => $error) {
                $messages[] = is_array($error) ? implode(' ', array_map('strval', $error)) : (string) $error;
            }

            return 'Domain said: '.implode(' ', $messages);
        }

        return is_string($response->json('message')) ? 'Domain said: '.$response->json('message') : 'Domain refused the listing ('.$response->status().').';
    }
}
