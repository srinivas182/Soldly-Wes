<?php

namespace App\Domain\Syndication\Connectors;

use App\Domain\Api\V2\ApiV2;
use App\Domain\Buyer\Models\BuyerInvitation;
use App\Domain\Crm\Models\CrmConnection;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Listing Loop (Sprint 13.5): a marketplace for homes before or instead of the portals. Only
 * off-market listings and pre-market previews (Sprint 9) go there; once a listing goes live on
 * the portals, sells or is withdrawn, it is taken off Listing Loop. The Sprint 8 compliance gates
 * still apply first, and previews never reach the main portals.
 */
class ListingLoopConnector implements PortalConnector
{
    public function configured(): bool
    {
        return (string) config('syndication.listing_loop.api_key') !== '';
    }

    /** An agency's off-market listing, or a draft being previewed to matched buyers (Sprint 9). */
    public static function eligible(Listing $listing): bool
    {
        if ($listing->status === ListingStatus::OffMarket) {
            return $listing->agency_id !== null;
        }

        return in_array($listing->status, [ListingStatus::Draft, ListingStatus::PendingApproval], true)
            && BuyerInvitation::query()->withoutGlobalScopes()->where('listing_id', $listing->id)->where('kind', 'preview')->exists();
    }

    /**
     * The agency's MRI Eagle already sends its off-market listings to Listing Loop, and the agency
     * chose Eagle to do it (Sprint 14.3), so SoldSolo doesn't send them too.
     */
    public static function eagleSends(?int $agencyId): bool
    {
        return $agencyId !== null && CrmConnection::query()->where('agency_id', $agencyId)->where('crm', 'eagle')->whereIn('status', CrmConnection::LIVE)->get()
            ->contains(fn (CrmConnection $c) => ($c->directions['listing_loop'] ?? null) === 'eagle');
    }

    public function send(Listing $listing, Portal $portal, AgencyPortalAccount $account, ListingPortalState $state): DeliveryResult
    {
        $ref = 'soldly-'.$listing->public_id;
        if (! self::eligible($listing) || self::eagleSends($listing->agency_id)) {
            if ($state->external_id === null) {
                return DeliveryResult::removed();
            }
            $this->call('DELETE', '/listings/'.rawurlencode($ref), $account);

            return DeliveryResult::removed();
        }
        // Shown as buyers would see it live; the copy is never saved.
        $copy = clone $listing;
        $copy->status = ListingStatus::Active;
        $data = app(ApiV2::class)->listing($copy, ['listings:read']);
        $response = $this->call('PUT', '/listings/'.rawurlencode($ref), $account, [
            'agency_id' => $account->portal_agency_id,
            'reference' => $ref,
            'stage' => $listing->status === ListingStatus::OffMarket ? 'off_market' : 'pre_market',
            'listing' => array_diff_key($data, array_flip(['status', 'url', 'portals', 'inspections'])),
        ]);
        if ($response['status'] === 422 || $response['status'] === 400) {
            $reason = $response['message'] ?? '';

            return DeliveryResult::rejected('Listing Loop refused it: '.($reason !== '' ? $reason : 'check the listing’s details.'), $response['status']);
        }

        return DeliveryResult::live(is_string($response['url'] ?? null) ? $response['url'] : null, $ref, 'On Listing Loop as '.($listing->status === ListingStatus::OffMarket ? 'off-market' : 'pre-market').'.', $response['status']);
    }

    public function report(Listing $listing, Portal $portal, AgencyPortalAccount $account, ListingPortalState $state): ?DeliveryResult
    {
        return null;
    }

    /**
     * @param  array<string, mixed>|null  $json
     * @return array{status: int, url?: mixed, message?: string}
     *
     * @throws PortalUnavailable
     */
    private function call(string $method, string $path, AgencyPortalAccount $account, ?array $json = null): array
    {
        try {
            $response = Http::withToken((string) config('syndication.listing_loop.api_key'))->acceptJson()->timeout(20)
                ->withHeaders(['X-Agency-Id' => (string) $account->portal_agency_id])
                ->send($method, rtrim((string) config('syndication.listing_loop.api_url'), '/').$path, $json !== null ? ['json' => $json] : []);
        } catch (Throwable $e) {
            throw new PortalUnavailable('Couldn’t reach Listing Loop: '.mb_substr($e->getMessage(), 0, 150));
        }
        if ($response->serverError() || $response->status() === 429) {
            throw new PortalUnavailable('Listing Loop is busy; trying again shortly.');
        }
        if ($response->status() === 401 || $response->status() === 403) {
            return ['status' => 422, 'message' => 'Listing Loop doesn’t recognise your agency ID. Check it on the Portals page.'];
        }

        return ['status' => $response->status(), 'url' => $response->json('url'), 'message' => (string) $response->json('message', '')];
    }
}
