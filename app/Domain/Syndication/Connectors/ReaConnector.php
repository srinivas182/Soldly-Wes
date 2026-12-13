<?php

namespace App\Domain\Syndication\Connectors;

use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Syndication\Reaxml\ReaxmlExporter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * realestate.com.au and realcommercial.com.au: REAXML uploaded through REA's partner platform
 * as SoldSolo, an approved listing provider. The upload is processed by REA, and the result
 * (accepted with the ad link, or the reason it was refused) is collected with report().
 *
 * Request and response shapes follow REA's partner documentation as summarised in
 * docs/integrations/portal-connectors.md and are confirmed in REA's sandbox before launch.
 */
class ReaConnector implements PortalConnector
{
    public function __construct(private readonly ReaxmlExporter $reaxml, private readonly ClientCredentials $tokens) {}

    public function configured(): bool
    {
        return filled(config('syndication.rea.client_id')) && filled(config('syndication.rea.client_secret'));
    }

    public function send(Listing $listing, Portal $portal, AgencyPortalAccount $account, ListingPortalState $state): DeliveryResult
    {
        $xml = $this->reaxml->document([$listing], $account->portal_agency_id, $account->agency_id);
        try {
            $response = Http::withToken($this->token())->timeout(30)
                ->withBody($xml, 'application/xml')
                ->post((string) config('syndication.rea.upload_url'));
        } catch (ConnectionException $e) {
            throw new PortalUnavailable('realestate.com.au could not be reached.', 0, $e);
        }

        if ($response->serverError() || $response->status() === 429) {
            throw new PortalUnavailable('realestate.com.au is busy ('.$response->status().').');
        }
        if (! $response->successful()) {
            return DeliveryResult::rejected($this->reason($response->json(), 'realestate.com.au refused the upload.'), $response->status());
        }

        return DeliveryResult::sending((string) $response->json('uploadId'), null, $response->status());
    }

    public function report(Listing $listing, Portal $portal, AgencyPortalAccount $account, ListingPortalState $state): ?DeliveryResult
    {
        try {
            $response = Http::withToken($this->token())->timeout(20)->get(rtrim((string) config('syndication.rea.report_url'), '/').'/'.$state->report_ref);
        } catch (ConnectionException $e) {
            throw new PortalUnavailable('realestate.com.au could not be reached.', 0, $e);
        }
        if (! $response->successful()) {
            throw new PortalUnavailable('realestate.com.au report not available ('.$response->status().').');
        }
        if ($response->json('progress') !== 'COMPLETE') {
            return null;
        }

        foreach ((array) $response->json('listings', []) as $row) {
            if (($row['uniqueId'] ?? null) !== ReaxmlExporter::uniqueId($listing)) {
                continue;
            }
            $messages = implode(' ', array_map('strval', (array) ($row['messages'] ?? [])));

            return match ($row['status'] ?? '') {
                'ACCEPTED' => in_array($listing->status, PublicListings::VISIBLE, true)
                    ? DeliveryResult::live(isset($row['url']) ? (string) $row['url'] : null, isset($row['listingId']) ? (string) $row['listingId'] : null, $messages ?: null)
                    : DeliveryResult::removed(),
                default => DeliveryResult::rejected($messages !== '' ? $messages : 'realestate.com.au refused the listing.'),
            };
        }

        return DeliveryResult::rejected('realestate.com.au did not include this listing in its report.');
    }

    private function token(): string
    {
        return $this->tokens->token((string) config('syndication.rea.token_url'), (string) config('syndication.rea.client_id'), (string) config('syndication.rea.client_secret'));
    }

    private function reason(mixed $json, string $fallback): string
    {
        if (is_array($json)) {
            foreach (['message', 'error_description', 'error'] as $key) {
                if (isset($json[$key]) && is_string($json[$key])) {
                    return $json[$key];
                }
            }
        }

        return $fallback;
    }
}
