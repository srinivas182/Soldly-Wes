<?php

namespace App\Http\Controllers\Webhooks;

use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Syndication\PortalListings;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Buyer enquiries from Domain (and Allhomes and commercialrealestate.com.au), sent by Domain's
 * webhook to an address that includes SoldSolo's secret token.
 */
class DomainEnquiryController extends Controller
{
    public function __invoke(Request $request, string $token, PortalListings $listings, ListingEnquiries $enquiries): JsonResponse
    {
        $expected = (string) config('syndication.domain.webhook_token');
        abort_if($expected === '' || ! hash_equals($expected, $token), 404);

        $data = $request->validate([
            'id' => ['required', 'string', 'max:100'],
            'providerAdId' => ['nullable', 'string', 'max:100'],
            'adId' => ['nullable'],
            'name' => ['nullable', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'message' => ['nullable', 'string', 'max:5000'],
        ]);

        $listing = $listings->byUniqueId($data['providerAdId'] ?? null);
        if ($listing === null && isset($data['adId'])) {
            foreach (Portal::query()->where('connector', 'domain')->pluck('id') as $portalId) {
                $listing ??= $listings->byExternalId((int) $portalId, (string) $data['adId']);
            }
        }
        if ($listing === null) {
            return response()->json(['status' => 'ignored'], 202); // not a SoldSolo listing
        }

        $enquiries->receive($listing, [
            'name' => (string) ($data['name'] ?? 'Buyer'),
            'email' => (string) $data['email'],
            'phone' => $data['phone'] ?? null,
            'message' => $data['message'] ?? null,
        ], EnquirySource::Domain, (string) $data['id']);

        return response()->json(['status' => 'received'], 202);
    }
}
