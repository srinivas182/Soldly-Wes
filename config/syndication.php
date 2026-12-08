<?php

return [
    /*
    | The licensed partner agency whose portal accounts carry private sales on Soldly's own
    | storefront (the portals accept listings only from agencies).
    */
    'house_agency_id' => env('SOLDLY_HOUSE_AGENCY_ID'),

    /*
    | Optional domain for enquiry relay addresses (listing-<id>@<domain>). When set, portal
    | enquiries by email come back to Soldly (Sprint 6 inbox) instead of going to the agency.
    */
    'enquiry_relay_domain' => env('SOLDLY_ENQUIRY_RELAY_DOMAIN'),

    /* Withdrawn and sold listings stay in pull feeds this long so portals see the change. */
    'feed_tail_days' => 30,
];
