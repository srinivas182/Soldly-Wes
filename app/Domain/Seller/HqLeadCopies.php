<?php

namespace App\Domain\Seller;

use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Listing\Models\Listing;
use App\Domain\Seller\Notifications\PrivateListingLeadCopy;
use App\Domain\Shared\Settings\Settings;
use Illuminate\Support\Facades\Notification;

/**
 * HQ gets a copy of every buyer lead on a private listing (Sprint 70.8, owner 30 Dec 2026). The seller still gets the
 * lead and answers it; the copy lets HQ check quality and follow up. HQ chooses the address and can switch it off.
 */
class HqLeadCopies
{
    public const ON = 'private_selling.lead_copies';

    public const EMAIL = 'private_selling.lead_copy_email';

    public function __construct(private readonly Settings $settings) {}

    public function on(): bool
    {
        return (bool) $this->settings->get(self::ON, true);
    }

    public function email(): string
    {
        $email = $this->settings->get(self::EMAIL);

        return is_string($email) && $email !== '' ? $email : (string) config('soldly.contact.support_email');
    }

    public function set(bool $on, string $email): void
    {
        $this->settings->set(self::ON, $on);
        $this->settings->set(self::EMAIL, $email);
    }

    /** Called for every new enquiry; only private listings are copied. */
    public function send(Enquiry $enquiry): void
    {
        if ($enquiry->listing_id === null || ! $this->on()) {
            return;
        }
        $listing = Listing::acrossAgencies()->find($enquiry->listing_id);
        if ($listing === null || $listing->agency_id !== null) {
            return;
        }
        Notification::route('mail', $this->email())->notify(new PrivateListingLeadCopy($enquiry, $listing));
    }
}
