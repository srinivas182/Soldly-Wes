<?php

namespace App\Domain\Listing\Public;

use App\Domain\Agency\Models\Agency;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Enums\EnquiryStatus;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Notifications\ListingEnquiryReceived;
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
     */
    public function receive(Listing $listing, array $data): Enquiry
    {
        $enquiry = Enquiry::acrossAgencies()->create([
            'listing_id' => $listing->id,
            'agency_id' => $listing->agency_id,
            'source' => EnquirySource::Storefront,
            'status' => EnquiryStatus::New,
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'message' => $data['message'] ?? null,
            'meta' => ['documents' => (bool) ($data['documents'] ?? false)],
            'received_at' => now(),
        ]);

        $recipients = $this->recipients($listing);
        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new ListingEnquiryReceived($enquiry, $listing));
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
