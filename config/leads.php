<?php

/* Sprint 11.1: lead routing. */
return [
    /* Minutes (in business hours) for the assigned agent's first reply before the lead moves on. */
    'reply_minutes' => (int) env('LEADS_REPLY_MINUTES', 15),
    /* Property types agents and rules can be matched on. */
    'property_types' => ['house' => 'House', 'unit' => 'Apartment or unit', 'townhouse' => 'Townhouse', 'land' => 'Land', 'rural' => 'Rural', 'other' => 'Other'],
];
