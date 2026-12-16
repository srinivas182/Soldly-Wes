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

    /*
    | The directory (Sprint 49.3): which cell each agency, site address and person is in. Empty means this
    | database, which is right while there is one cell. With two or more cells, every cell points this at the
    | same small directory database (a 'directory' connection in config/database.php).
    */
    'directory_connection' => env('CELL_DIRECTORY_CONNECTION'),

    /*
    | The router: sends a visit, sign-in, API call or webhook that belongs to another cell to that cell.
    | Off until there is a second cell.
    */
    'router' => (bool) env('CELL_ROUTER', false),

    /*
    | The database lock per agency (Sprint 49.2b): off, observe (log statements it would limit, to review them)
    | or on. It only takes effect when the app connects as its own database role, not the tables' owner, and
    | with direct or session-pooled connections (DB_EMULATE_PREPARES=false).
    */
    'agency_lock' => env('AGENCY_DB_LOCK', 'off'),

    /*
    | Moving an agency between cells (Sprint 49.4): the disk both cells can read (the shared Spaces bucket in
    | production) for the move file, and the folder each cell keeps its files in on Spaces.
    */
    'move_disk' => env('CELL_MOVE_DISK', 'local'),

    /*
    | Sprint 49.5: write this cell's listings to the platform-wide index and search it on the main site (on in
    | every cell once there are two), and the key cells sign HQ settings and figures with.
    */
    'global_index' => (bool) env('CELL_GLOBAL_INDEX', false),
    'shared_key' => env('CELL_SHARED_KEY'),

    /** HQ records the home cell sends to every other cell. */
    'hq_tables' => ['platform_settings', 'agency_plans', 'seller_packages'],

    /** Name of the cookie the edge reads to send a visitor straight to their cell. */
    'cookie' => 'soldly_cell',
];
