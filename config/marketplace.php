<?php

/*
| The Get Help marketplace (Sprint 10): fixed-price tasks local licensed agencies do for private
| sellers. Fees, response times, cancellations and the ranking weights live here.
*/

return [

    /*
    | Task types. 'licensed' tasks are real estate agent work: only a licensed agent does them,
    | under a signed task agreement. 'access' is what the agency can open on the listing during the
    | task. 'assisted' tasks are included in the Assisted package.
    */
    'tasks' => [
        'price_review' => [
            'label' => 'Price review',
            'help' => 'A local agent looks at your home and recent sales and gives you a written price range.',
            'includes' => 'A visit (or a desktop review), comparable sales and a written price range.',
            'minutes' => 60, 'licensed' => true, 'access' => [], 'assisted' => false, 'scheduled' => false,
        ],
        'host_open_home' => [
            'label' => 'Host an open home',
            'help' => 'An agent opens your home, welcomes buyers, checks them in and sends you their feedback.',
            'includes' => 'Up to 45 minutes on site, buyer check-in and a feedback report.',
            'minutes' => 60, 'licensed' => true, 'access' => ['inspections'], 'assisted' => true, 'scheduled' => true,
        ],
        'host_private' => [
            'label' => 'Host a private inspection',
            'help' => 'An agent shows one buyer through at a booked time.',
            'includes' => 'Up to 30 minutes on site and the buyer\'s feedback.',
            'minutes' => 45, 'licensed' => true, 'access' => ['inspections'], 'assisted' => true, 'scheduled' => true,
        ],
        'negotiate' => [
            'label' => 'Negotiate offers',
            'help' => 'An agent talks to buyers and negotiates for you, until a contract is signed.',
            'includes' => 'Negotiation in the offers room and by phone, to a signed contract.',
            'minutes' => 0, 'licensed' => true, 'access' => ['offers'], 'assisted' => true, 'scheduled' => false,
        ],
        'paperwork' => [
            'label' => 'Run the paperwork',
            'help' => 'An agent works with your conveyancer from signed contract to settlement.',
            'includes' => 'Deposit, conditions and dates followed up with both conveyancers to settlement.',
            'minutes' => 0, 'licensed' => true, 'access' => ['legal'], 'assisted' => false, 'scheduled' => false,
        ],
        'signboard' => [
            'label' => 'Signboard put up and taken down',
            'help' => 'Your For Sale board put up, and taken down after the sale.',
            'includes' => 'Install with a photo, and removal after settlement.',
            'minutes' => 30, 'licensed' => false, 'access' => [], 'assisted' => false, 'scheduled' => false,
        ],
    ],

    /* What the agent works through for each task (Sprint 10.3 workspace). */
    'checklists' => [
        'price_review' => ['Look at the property or its photos', 'Pick comparable recent sales', 'Write the price review with a price range'],
        'host_open_home' => ['Confirm the time with the seller', 'Arrive 15 minutes early and set up the check-in', 'Run the open home and register every group', 'Lock up and send feedback'],
        'host_private' => ['Confirm the time with the buyer and the seller', 'Run the inspection', 'Send feedback'],
        'negotiate' => ['Read the offers and the seller\'s goals', 'Talk to the buyers', 'Recommend an offer to the seller', 'Get the contract signed'],
        'paperwork' => ['Check the contract and disclosure are ready', 'Send the contract for signing', 'Track the steps to settlement'],
        'signboard' => ['Book the install', 'Put the board up and take a photo', 'Take the board down after the sale and take a photo'],
    ],

    /* SoldSolo's fee, taken from the agency's price (basis points: 1500 = 15%). */
    'fee_bps' => 1500,

    /* Agencies answer within this many business hours (or minutes, for urgent jobs). */
    'response_hours' => 4,
    'urgent_minutes' => 60,

    /* Jobs due within this many hours are urgent: sent to several agencies at once. */
    'urgent_within_hours' => 48,
    'urgent_fanout' => 5,
    'urgent_give_up_minutes' => 120,

    /* The seller confirms "done", or it is confirmed this many hours after the agency marks it done. */
    'auto_confirm_hours' => 48,

    /* Cancellations by the seller: free until this many hours before; then this share is charged. */
    'free_cancel_hours' => 24,
    'late_cancel_bps' => 5000,

    /* Reviews: written within this many days of the task being confirmed. */
    'review_days' => 30,

    /* Moving to full service: the agency pays SoldSolo this share of its commission (bps). */
    'referral_bps' => 2000,
    'refund_unused_days' => 30,

    /* Ranking weights (out of 100) and the reviews needed before a rating counts fully. */
    'ranking' => [
        'distance' => 25,
        'rating' => 30,
        'response' => 15,
        'completion' => 15,
        'price' => 15,
        'rating_prior' => 4.5,
        'rating_prior_weight' => 5,
        'new_agency_jobs' => 5,
    ],

    /*
    | Task agreements, by state. Where a state's rules call for its approved guide to be given
    | before an agency agreement is signed, the guide goes to the seller when the agency accepts and
    | the agreement follows after wait_business_days. The property lawyer confirms the wording
    | (decision 5) before launch.
    */
    'agreements' => [
        'NSW' => ['guide' => 'Agency agreements for the sale of residential property (NSW Fair Trading)', 'guide_url' => 'https://www.nsw.gov.au/housing-and-construction/property-professionals/agency-agreements-approved-guide', 'wait_business_days' => 1],
    ],

    /* How many agencies the shortlist shows. */
    'shortlist' => 3,

];
