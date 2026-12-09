<?php

/*
| Sprint 8.5: the net proceeds calculator. Estimates only, never tax or legal advice. The admin can
| change these in Plans and pricing. Discharge fees are the state land registry's fee to register a
| mortgage discharge; where no figure is set, sellers are asked to check with their conveyancer.
*/

return [
    /* Registering a mortgage discharge, in cents, 2026-27. */
    'discharge_fee_cents' => ['NSW' => 18273, 'VIC' => 12920, 'WA' => 22510, 'QLD' => null, 'SA' => null, 'TAS' => null, 'ACT' => null, 'NT' => null],

    /* A typical conveyancing fee to start from (sellers change it to their quote), in cents. */
    'conveyancing_cents' => 155000,

    /* Foreign resident capital gains withholding without a clearance certificate. */
    'withholding_rate' => 0.15,
];
