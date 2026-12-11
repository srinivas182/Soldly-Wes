<?php

/*
| The contract of sale bundle (Sprint 17.1): ordered at checkout from SoldSolo's partner conveyancing
| firm, which uploads the documents into the seller's vault. The partner's name and email and the
| price in each state are platform settings (config/settings.php, contracts.*).
*/

return [
    /** Checklist items (config/compliance.php) the partner prepares, by state. */
    'bundles' => [
        'NSW' => ['label' => 'Contract for sale with the prescribed documents', 'rules' => ['nsw_contract']],
        'ACT' => ['label' => 'Draft contract and building enquiry documents', 'rules' => ['act_contract', 'act_building_enquiry']],
        'VIC' => ['label' => 'Section 32 vendor statement and contract of sale', 'rules' => ['vic_section_32', 'vic_contract']],
        'QLD' => ['label' => 'Form 2 disclosure, certificates and contract', 'rules' => ['qld_form_2', 'qld_certificates', 'qld_contract']],
        'SA' => ['label' => 'Form 1 vendor statement and contract', 'rules' => ['sa_form_1', 'sa_contract']],
        'WA' => ['label' => 'Offer and Acceptance, ready for buyers', 'rules' => ['wa_offer_acceptance']],
        'TAS' => ['label' => 'Contract of sale', 'rules' => ['tas_contract']],
        'NT' => ['label' => 'Contract of sale', 'rules' => ['nt_contract']],
    ],

    /** Business days the partner has, from the seller's details. */
    'due_business_days' => 5,
];
