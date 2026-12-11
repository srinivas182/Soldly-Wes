<?php

namespace App\Console\Commands;

use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Syndication\Connectors\ClientCredentials;
use App\Domain\Syndication\Connectors\PortalUnavailable;
use App\Domain\Syndication\PortalListings;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Brings buyer enquiries from realestate.com.au back into SoldSolo: stored with the listing and
 * emailed to the seller or agency, exactly like enquiries from the listing page.
 */
class FetchPortalLeads extends Command
{
    protected $signature = 'soldly:portals:leads';

    protected $description = 'Fetch new buyer enquiries from realestate.com.au';

    public function handle(ClientCredentials $tokens, PortalListings $listings, ListingEnquiries $enquiries): int
    {
        if (blank(config('syndication.rea.client_id')) || blank(config('syndication.rea.client_secret'))) {
            $this->info('realestate.com.au is not set up yet.');

            return self::SUCCESS;
        }

        $since = (string) Cache::get('rea-leads-since', now()->subDay()->toIso8601String());
        try {
            $token = $tokens->token((string) config('syndication.rea.token_url'), (string) config('syndication.rea.client_id'), (string) config('syndication.rea.client_secret'));
            $response = Http::withToken($token)->timeout(30)->acceptJson()->get((string) config('syndication.rea.leads_url'), ['since' => $since]);
        } catch (PortalUnavailable|ConnectionException $e) {
            $this->warn('realestate.com.au could not be reached: '.$e->getMessage());

            return self::SUCCESS;
        }
        if (! $response->successful()) {
            $this->warn('realestate.com.au leads failed ('.$response->status().').');

            return self::SUCCESS;
        }

        $count = 0;
        $latest = $since;
        foreach ((array) $response->json('enquiries', []) as $lead) {
            $listing = $listings->byUniqueId(isset($lead['listingUniqueId']) ? (string) $lead['listingUniqueId'] : null);
            if ($listing === null || ! isset($lead['email'])) {
                continue;
            }
            $enquiries->receive($listing, [
                'name' => (string) ($lead['name'] ?? 'Buyer'),
                'email' => (string) $lead['email'],
                'phone' => isset($lead['phone']) ? (string) $lead['phone'] : null,
                'message' => isset($lead['message']) ? (string) $lead['message'] : null,
            ], EnquirySource::RealEstateComAu, isset($lead['id']) ? (string) $lead['id'] : null);
            $count++;
            $latest = max($latest, (string) ($lead['createdAt'] ?? $latest));
        }
        Cache::forever('rea-leads-since', $latest);
        $this->info("{$count} enquiries from realestate.com.au.");

        return self::SUCCESS;
    }
}
