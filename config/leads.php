<?php

/* Sprint 11.1: lead routing. */
return [
    /* Minutes (in business hours) for the assigned agent's first reply before the lead moves on. */
    'reply_minutes' => (int) env('LEADS_REPLY_MINUTES', 15),
    /* How likely each stage is to end in a sale, for the commission forecast. */
    'stage_weights' => ['new' => 0.05, 'appraisal_booked' => 0.1, 'appraised' => 0.2, 'proposal_sent' => 0.3, 'authority_signed' => 0.6, 'listed' => 0.7,
        'under_offer' => 0.9, 'sold' => 1.0, 'settled' => 1.0, 'lost' => 0.0],
    /* Days after an appraisal before the agent is nudged to send a proposal. */
    'proposal_nudge_days' => 2,
    /* What the agent covers at an appraisal. */
    'appraisal_checklist' => ['Walk through the home and note its condition', 'Ask about the owners\' timing and plans', 'Explain the method of sale', 'Agree the next step'],
    /* Property types agents and rules can be matched on. */
    'property_types' => ['house' => 'House', 'unit' => 'Apartment or unit', 'townhouse' => 'Townhouse', 'land' => 'Land', 'rural' => 'Rural', 'other' => 'Other'],
];
