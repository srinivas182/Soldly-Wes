<?php

return [
    /*
     * "Bring your data" (Sprint 34.2): old systems whose real exports have passed every check.
     * Until a system is listed here, every column matched from its files is shown for the agency
     * to confirm. Comma-separated keys from AgencyMoves::SOURCES (eagle, vaultre, rex, agentbox, mantis).
     */
    'verified_vendors' => array_values(array_filter(array_map('trim', explode(',', (string) env('IMPORT_VERIFIED_VENDORS', ''))))),
];
