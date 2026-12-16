<?php

/*
| Which cell this installation is (Sprint 49). A cell is a complete copy of the platform serving a share of
| agencies. Leave CELL_ID empty in the first (home) cell: ids it hands out carry no cell, and the router
| treats anything without a cell as the home cell, so nothing already in Stripe, inboxes or partners'
| systems needs changing. Every other cell sets its number (2, 3, ...).
*/

return [
    'id' => env('CELL_ID'),
    'home' => '1',
];
