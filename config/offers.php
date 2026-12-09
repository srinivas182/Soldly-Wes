<?php

/*
| Sprint 7: offers. What buyers are told before they offer, per state. Plain words, kept short.
| Have a property lawyer review each state's wording before launch (Sprint 7 decision 3).
*/

return [
    'general' => 'This is a written offer, not a contract. The seller can accept, counter or decline it, and you can update or withdraw it until it is accepted. Have a conveyancer or solicitor check the contract before you sign anything.',

    'states' => [
        'NSW' => 'In NSW the sale is binding only when contracts are exchanged. Residential buyers usually have a 5 business day cooling-off period after exchange (it can be waived). You can keep making offers until contracts are exchanged.',
        'VIC' => 'In Victoria the sale is binding when both sides sign the contract. Private sale buyers usually have 3 clear business days to cool off; this does not apply to auctions or sales close to an auction.',
        'QLD' => 'In Queensland the sale is binding when both sides sign the contract. Buyers usually have a 5 business day cooling-off period, which costs 0.25% of the price to use.',
        'WA' => 'In Western Australia offers are usually made on a signed Offer and Acceptance form, which binds both sides once the seller accepts it. There is no cooling-off period. This online offer is not that form: the seller will send you the Offer and Acceptance to sign if they want to go ahead.',
        'SA' => 'In South Australia the sale is binding when both sides sign the contract. Buyers usually have 2 clear business days to cool off.',
        'TAS' => 'In Tasmania the sale is binding when both sides sign the contract. There is no automatic cooling-off period unless the contract includes one.',
        'ACT' => 'In the ACT the sale is binding when contracts are exchanged. Buyers usually have a 5 business day cooling-off period after exchange (it can be waived).',
        'NT' => 'In the Northern Territory the sale is binding when both sides sign the contract. Buyers usually have 4 business days to cool off.',
    ],

    /* Seller packages and agency plans that include the full offers room (as advertised since Sprint 2). */
    'room' => [
        'seller_packages' => ['plus', 'assisted'],
        'agency_plans' => ['pro', 'network'],
    ],
];
