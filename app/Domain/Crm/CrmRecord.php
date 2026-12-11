<?php

namespace App\Domain\Crm;

use Illuminate\Support\Carbon;

/**
 * A record as a CRM holds it, in SoldSolo's own field names (Sprint 14). Connectors translate to and
 * from each CRM's format, so the sync engine only ever sees these.
 *
 * Fields by type:
 * - contact: name, email, mobile, kind (buyer, vendor, other), opted_out (bool), owner (CRM user ID)
 * - listing: listing_type, property_type, unit_number, street_number, street_name, suburb_name, state,
 *   postcode, headline, description, price_min, price_max, price_display, bedrooms, bathrooms,
 *   car_spaces, land_area, status, owner
 * - deal: name, email, phone, address, stage, expected_price, owner, contact (CRM contact ID)
 * - note: about_type (contact, listing, deal), about (CRM ID), body, at, kind
 * - task: title, due_at, done, owner, about_type, about
 */
final class CrmRecord
{
    /** @param  array<string, mixed>  $values */
    public function __construct(
        public readonly string $type,
        public readonly string $remoteId,
        public readonly array $values,
        public readonly ?Carbon $updatedAt = null,
        public readonly bool $deleted = false,
    ) {}
}
