<?php

/*
| Sprint 8.3 and 8.5: the steps from an accepted offer to settlement, and the rules used to work
| out their dates. Business days skip weekends and the public holidays below. Have a property
| lawyer confirm the cooling-off rules (Sprint 8 decision 11).
*/

return [
    /* Steps in the order they usually happen. 'states' limits a step to some states; 'condition' to offers with that condition. */
    'milestones' => [
        'contract_signed' => ['label' => 'Contract signed by both sides'],
        'exchanged' => ['label' => 'Contracts exchanged', 'states' => ['NSW', 'ACT']],
        'cooling_off_ends' => ['label' => 'Cooling-off ends', 'states' => ['NSW', 'VIC', 'QLD', 'SA', 'ACT', 'NT']],
        'deposit_paid' => ['label' => 'Deposit paid'],
        'finance_approved' => ['label' => 'Finance approved', 'condition' => 'finance'],
        'building_pest' => ['label' => 'Building and pest inspection done', 'condition' => 'building_pest'],
        'sale_of_home' => ['label' => 'Buyer\'s home sold', 'condition' => 'sale_of_home'],
        'other_condition' => ['label' => 'Other conditions met', 'condition' => 'other'],
        'unconditional' => ['label' => 'Unconditional'],
        'clearance_certificate' => ['label' => 'ATO clearance certificate given to the buyer'],
        'settlement_booked' => ['label' => 'Settlement booked'],
        'settled' => ['label' => 'Settled'],
        'keys' => ['label' => 'Keys handed over'],
    ],

    /* Cooling-off per state: business days after the contract is signed (or exchanged). */
    'cooling_off_days' => ['NSW' => 5, 'VIC' => 3, 'QLD' => 5, 'SA' => 2, 'ACT' => 5, 'NT' => 4, 'WA' => 0, 'TAS' => 0],

    /* Days after the contract to pay the deposit, when the offer doesn't say. */
    'deposit_days' => 1,

    /* National and state public holidays (YYYY-MM-DD) used for business days. Keep a year ahead. */
    'holidays' => [
        'ALL' => ['2026-12-25', '2026-12-28', '2027-01-01', '2027-01-26', '2027-03-26', '2027-03-29', '2027-04-26', '2027-12-27', '2027-12-28'],
        'NSW' => ['2027-03-27', '2027-06-14', '2027-10-04'],
        'VIC' => ['2027-03-08', '2027-03-27', '2027-06-14', '2027-11-02'],
        'QLD' => ['2027-03-27', '2027-05-03', '2027-10-04'],
        'SA' => ['2027-03-08', '2027-03-27', '2027-06-14', '2027-10-04'],
        'WA' => ['2027-03-01', '2027-06-07', '2027-09-27'],
        'TAS' => ['2027-03-08', '2027-03-29'],
        'ACT' => ['2027-03-08', '2027-03-27', '2027-06-14', '2027-10-04'],
        'NT' => ['2027-03-27', '2027-05-03', '2027-06-14', '2027-08-02'],
    ],

    /* Timezone per state for deadlines (cooling-off ends at 5pm local time). */
    'timezones' => ['NSW' => 'Australia/Sydney', 'VIC' => 'Australia/Melbourne', 'QLD' => 'Australia/Brisbane', 'SA' => 'Australia/Adelaide',
        'WA' => 'Australia/Perth', 'TAS' => 'Australia/Hobart', 'ACT' => 'Australia/Sydney', 'NT' => 'Australia/Darwin'],

    /* Conveyancer links stop working this many days after settlement; buyer document links after this many. */
    'conveyancer_link_days' => 60,
    'buyer_link_days' => 30,
];
