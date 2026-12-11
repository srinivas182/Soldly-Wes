<?php

namespace App\Http\Controllers\Api\V2;

use App\Domain\Api\V2\Problem;
use App\Domain\Contact\Contacts;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inbox\Inbox;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Public\ListingEnquiries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Enquiries in API v2 (Sprint 13.2). Reading needs enquiries:read; a partner's own form sends
 * enquiries with enquiries:write, and they go through the same steps as SoldSolo's own forms:
 * the inbox and spam checks, buyer matching, the agent's notification, and consent recorded
 * only when the partner's form asked for it, with its wording.
 */
class EnquiriesController extends ApiV2Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['since' => ['nullable', 'date'], 'listing_id' => ['nullable', 'string', 'max:30']]);
        [$limit, $cursor] = $this->page($request);
        $rows = Enquiry::acrossAgencies()->whereIn('listing_id', $this->listings->scope($this->client($request))->select('id'))
            ->when(isset($data['since']), fn ($q) => $q->where('received_at', '>=', $data['since']))
            ->when(isset($data['listing_id']), fn ($q) => $q->whereIn('listing_id', $this->listings->scope($this->client($request))->where('public_id', strtolower((string) $data['listing_id']))->select('id')))
            ->where('id', '>', $cursor)->with('listing')->orderBy('id')->limit($limit + 1)->get();
        $page = $rows->take($limit);

        return response()->json(['data' => $page->map(fn (Enquiry $e) => $this->v2->enquiry($e))->values(), 'next_cursor' => $rows->count() > $limit ? (string) $page->last()?->id : null]);
    }

    public function show(Request $request, int $enquiry): JsonResponse
    {
        $model = Enquiry::acrossAgencies()->whereIn('listing_id', $this->listings->scope($this->client($request))->select('id'))->whereKey($enquiry)->with('listing')->firstOrFail();

        return response()->json(['data' => $this->v2->enquiry($model)]);
    }

    public function store(Request $request, ListingEnquiries $enquiries, Contacts $contacts): JsonResponse
    {
        $data = $request->validate([
            'listing_id' => ['required', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +()-]{8,}$/'],
            'message' => ['nullable', 'string', 'max:2000'],
            'wants_documents' => ['boolean'],
            'marketing_consent' => ['nullable', 'array'],
            'marketing_consent.given' => ['required_with:marketing_consent', 'boolean'],
            'marketing_consent.wording' => ['required_if:marketing_consent.given,true', 'nullable', 'string', 'min:20', 'max:500'],
        ], ['marketing_consent.wording.required_if' => 'Send the exact consent wording your form showed, so the agency can prove consent.']);
        $client = $this->client($request);
        $listing = $this->listings->scope($client)->where('public_id', strtolower($data['listing_id']))->first();
        if ($listing === null || ! in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer], true)) {
            return Problem::response(422, 'listing_not_open', 'That listing isn’t taking enquiries.');
        }
        $enquiry = $enquiries->receive($listing, [
            'name' => (string) $data['name'], 'email' => (string) $data['email'], 'phone' => $data['phone'] ?? null,
            'message' => $data['message'] ?? null, 'documents' => (bool) ($data['wants_documents'] ?? false),
        ], EnquirySource::Partner, null, $client->name);
        if (($data['marketing_consent']['given'] ?? false) === true) {
            $contact = $contacts->match(Inbox::ownerFor($listing), (string) $data['name'], (string) $data['email'], $data['phone'] ?? null, 'enquiry:partner');
            $contacts->giveConsent($contact, 'partner:'.mb_substr($client->name, 0, 50), null, null, (string) $data['marketing_consent']['wording']);
        }

        return response()->json(['data' => $this->v2->enquiry($enquiry->load('listing'))], 201);
    }
}
