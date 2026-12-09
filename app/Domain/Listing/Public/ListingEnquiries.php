<?php

namespace App\Domain\Listing\Public;

use App\Domain\Agency\Models\Agency;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Enums\EnquiryStatus;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inbox\Inbox;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Notifications\ListingEnquiryReceived;
use App\Domain\Vault\Disclosure;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Enquiries from a listing page. Stored for the dashboards (and the Sprint 6 inbox) and emailed
 * to whoever answers buyers: the private seller, otherwise the listing agent, otherwise the
 * agency's principals.
 */
class ListingEnquiries
{
    /**
     * @param  array{name: string, email: string, phone?: string|null, message?: string|null, documents?: bool}  $data
     * @param  string|null  $externalId  the portal's id for the enquiry; the same enquiry is never stored twice
     */
    public function receive(Listing $listing, array $data, EnquirySource $source = EnquirySource::Storefront, ?string $externalId = null): Enquiry
    {
        if ($externalId !== null) {
            $existing = Enquiry::acrossAgencies()->where('listing_id', $listing->id)->where('source', $source->value)->where('meta->external_id', $externalId)->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        $enquiry = Enquiry::acrossAgencies()->create([
            'listing_id' => $listing->id,
            'agency_id' => $listing->agency_id,
            'source' => $source,
            'status' => EnquiryStatus::New,
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'message' => $data['message'] ?? null,
            'meta' => array_filter(['documents' => (bool) ($data['documents'] ?? false), 'external_id' => $externalId], fn ($v) => $v !== null),
            'received_at' => now(),
        ]);

        // Every enquiry starts or joins a conversation in the inbox (Sprint 6.1).
        $conversation = app(Inbox::class)->fromEnquiry($enquiry, $listing);
        // Documents the seller shares with every buyer go straight to a buyer who asks for them.
        if (($data['documents'] ?? false) && $conversation->contact !== null) {
            app(Disclosure::class)->autoShare($listing, $conversation->contact);
        }

        $recipients = app(Inbox::class)->recipients($conversation);
        if ($recipients->isNotEmpty() && $conversation->status !== 'spam') {
            Notification::send($recipients, new ListingEnquiryReceived($enquiry, $listing, $conversation));
        }

        return $enquiry;
    }

    /**
     * @return Collection<int, User>
     */
    public function recipients(Listing $listing): Collection
    {
        if ($listing->seller_id !== null && ($seller = $listing->seller) !== null) {
            return collect([$seller]);
        }
        if ($listing->lead_agent_id !== null && ($agent = $listing->leadAgent) !== null) {
            return collect([$agent]);
        }
        $agency = $listing->agency_id !== null ? Agency::query()->find($listing->agency_id) : null;

        return $agency !== null ? $agency->principals()->values() : collect();
    }
}
