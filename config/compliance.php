<?php

/*
| Sprint 8: the state compliance wizard. What each state needs, who prepares it, when it is due and
| what happens if it is missing. Plain words, never advice. A law change is a change here plus a
| test, not new code. Each rule records its source and the date it was last checked.
|
| Have a property lawyer review every state's wording before launch (Sprint 8 decision 11).
|
| Rule fields:
|   label, about, who, when, consequence  shown to the seller or agent
|   document   true: done means a document is in the vault
|   kind       the vault document kind an upload is filed as
|   gate       'live' (can't go live without it) or 'signing' (can't send a contract to a buyer
|              for signing without it), or null (reminders and warnings only)
|   applies    'all', 'built' (not vacant land) or 'strata'
|   optional   true: can be marked not applicable, with a reason (no pool, never lived in)
|   field      a listing field that must also be filled in (the ACT energy rating)
|   max_age_days  how old the document may be when the listing is first advertised
*/

return [
    /* When each item is due, in the order the checklist shows them. */
    'when' => [
        'at_listing' => 'Start now',
        'before_marketing' => 'Before the property is advertised',
        'before_signing' => 'Before a buyer signs',
        'before_settlement' => 'Before settlement',
    ],

    'who' => [
        'seller' => 'You',
        'conveyancer' => 'Your conveyancer or solicitor',
        'settlement_agent' => 'Your settlement agent',
        'inspector' => 'A licensed inspector',
        'assessor' => 'An accredited energy assessor',
        'pool_certifier' => 'A pool safety inspector or certifier',
        'ato' => 'You, with the ATO (each owner applies)',
    ],

    /* Property types that are usually strata or community titled. */
    'strata_types' => ['unit', 'apartment', 'townhouse', 'villa', 'studio', 'flat', 'serviced_apartment', 'retirement'],

    /* Vacant land: no building, pest or energy reports. */
    'land_types' => ['residential_land', 'rural_land', 'cropping', 'dairy', 'livestock', 'horticulture'],

    'kinds' => [
        'contract' => 'Contract of sale',
        'section_32' => 'Section 32 vendor statement',
        'form_2' => 'Form 2 seller disclosure statement',
        'form_1' => 'Form 1 vendor statement',
        'certificate' => 'Certificate or search',
        'building_report' => 'Building report',
        'pest_report' => 'Pest report',
        'pool_certificate' => 'Pool certificate',
        'strata_report' => 'Strata or body corporate',
        'eer' => 'Energy efficiency rating',
        'offer_acceptance' => 'Offer and Acceptance',
        'clearance_certificate' => 'ATO clearance certificate',
        'other' => 'Other',
    ],

    'common' => [
        'clearance_certificate' => [
            'label' => 'ATO clearance certificate',
            'about' => 'Every owner who is an Australian resident for tax needs a foreign resident capital gains withholding clearance certificate from the ATO, given to the buyer at or before settlement. Each owner applies separately, online. It can take up to 28 days and lasts 12 months, so apply now.',
            'who' => 'ato',
            'when' => 'at_listing',
            'consequence' => 'Without it, the buyer must keep back 15% of the price and pay it to the ATO. You only get it back after your tax return.',
            'document' => true,
            'kind' => 'clearance_certificate',
            'gate' => null,
            'applies' => 'all',
            'link' => 'https://www.ato.gov.au/clearancecertificate',
            'source' => 'ATO, Australian residents and clearance certificates',
            'checked' => '2026-12-09',
        ],
    ],

    'states' => [
        'NSW' => [
            'nsw_contract' => [
                'label' => 'Contract for sale, with the prescribed documents',
                'about' => 'The contract must be ready before you advertise, with a title search, the registered plan and dealings, a drainage diagram, and a planning certificate (section 10.7) from the council attached. A smoke alarm and loose-fill asbestos notice is included where it applies.',
                'who' => 'conveyancer',
                'when' => 'before_marketing',
                'consequence' => 'If a prescribed document is missing, the buyer may cancel the contract within 14 days of exchange.',
                'document' => true,
                'kind' => 'contract',
                'gate' => 'live',
                'applies' => 'all',
                'source' => 'Conveyancing Act 1919 s52A; Conveyancing (Sale of Land) Regulation 2022, Schedule 1',
                'checked' => '2026-12-09',
            ],
            'nsw_pool' => [
                'label' => 'Swimming pool certificate',
                'about' => 'If there is a swimming pool or spa, a certificate of compliance, an occupation certificate or a certificate of non-compliance must be attached to the contract.',
                'who' => 'pool_certifier',
                'when' => 'before_marketing',
                'consequence' => 'It is a prescribed document: without it the buyer may cancel the contract within 14 days of exchange.',
                'document' => true,
                'kind' => 'pool_certificate',
                'gate' => 'live',
                'applies' => 'built',
                'optional' => true,
                'source' => 'Conveyancing (Sale of Land) Regulation 2022, Schedule 1',
                'checked' => '2026-12-09',
            ],
        ],

        'VIC' => [
            'vic_section_32' => [
                'label' => 'Section 32 vendor statement',
                'about' => 'The vendor statement sets out the title, mortgages, easements, planning, building permits, outgoings and (for apartments) the owners corporation certificate. You sign it, and every buyer must have it before they sign. Agents must make it available within 14 days of advertising a private sale, or at least 14 days before an auction.',
                'who' => 'conveyancer',
                'when' => 'before_signing',
                'consequence' => 'If the buyer does not get a complete, accurate Section 32 before signing, the contract is not binding on them.',
                'document' => true,
                'kind' => 'section_32',
                'gate' => 'signing',
                'applies' => 'all',
                'agency_days' => 14,
                'source' => 'Sale of Land Act 1962 s32; Consumer Affairs Victoria',
                'checked' => '2026-12-09',
            ],
            'vic_contract' => [
                'label' => 'Contract of sale',
                'about' => 'In a Victorian private sale the buyer makes their offer by signing the contract, and you accept by signing it too.',
                'who' => 'conveyancer',
                'when' => 'before_signing',
                'consequence' => 'Without a contract there is nothing for a buyer to sign.',
                'document' => true,
                'kind' => 'contract',
                'gate' => 'signing',
                'applies' => 'all',
                'source' => 'Consumer Affairs Victoria, selling property by private sale',
                'checked' => '2026-12-09',
            ],
        ],

        'QLD' => [
            'qld_form_2' => [
                'label' => 'Form 2 seller disclosure statement',
                'about' => 'Since 1 August 2025 you must give every buyer a completed Form 2, signed by you (electronic signing is fine), before they sign the contract. It covers title, encumbrances, planning, flooding, pools, rates and body corporate.',
                'who' => 'conveyancer',
                'when' => 'before_signing',
                'consequence' => 'If the Form 2 is missing or materially wrong, the buyer may be able to end the contract up to settlement.',
                'document' => true,
                'kind' => 'form_2',
                'gate' => 'signing',
                'applies' => 'all',
                'source' => 'Property Law Act 2023 (Qld) s99; Queensland seller disclosure scheme',
                'checked' => '2026-12-09',
            ],
            'qld_certificates' => [
                'label' => 'Prescribed certificates',
                'about' => 'The certificates that go with the Form 2: the title search and registered plan, any pool safety certificate (or notice of no certificate), and for units and townhouses the body corporate certificate and community management statement.',
                'who' => 'conveyancer',
                'when' => 'before_signing',
                'consequence' => 'A missing prescribed certificate can let the buyer end the contract up to settlement.',
                'document' => true,
                'kind' => 'certificate',
                'gate' => 'signing',
                'applies' => 'all',
                'source' => 'Property Law Act 2023 (Qld); Property Law Regulation 2024',
                'checked' => '2026-12-09',
            ],
            'qld_contract' => [
                'label' => 'Contract of sale',
                'about' => 'The contract the buyer and you sign. In Queensland conveyancing is done by a solicitor.',
                'who' => 'conveyancer',
                'when' => 'before_signing',
                'consequence' => 'Without a contract there is nothing for a buyer to sign.',
                'document' => true,
                'kind' => 'contract',
                'gate' => null,
                'applies' => 'all',
                'source' => 'Queensland Law Society',
                'checked' => '2026-12-09',
            ],
        ],

        'SA' => [
            'sa_form_1' => [
                'label' => 'Form 1 vendor statement',
                'about' => 'The vendor statement covers title, mortgages, easements, zoning and outgoings, and the buyer\'s cooling-off rights. Best given before the buyer signs; it must be served at least 10 clear days before settlement.',
                'who' => 'conveyancer',
                'when' => 'before_signing',
                'consequence' => 'The buyer\'s 2 clear business days to cool off only start once both the contract is signed and the Form 1 is served. A wrong Form 1 can let them cancel.',
                'document' => true,
                'kind' => 'form_1',
                'gate' => null,
                'applies' => 'all',
                'source' => 'Land and Business (Sale and Conveyancing) Act 1994 s7; Regulations 2025',
                'checked' => '2026-12-09',
            ],
            'sa_contract' => [
                'label' => 'Contract of sale',
                'about' => 'The written contract the buyer and you sign.',
                'who' => 'conveyancer',
                'when' => 'before_signing',
                'consequence' => 'Without a contract there is nothing for a buyer to sign.',
                'document' => true,
                'kind' => 'contract',
                'gate' => null,
                'applies' => 'all',
                'source' => 'SA Government, selling a property yourself',
                'checked' => '2026-12-09',
            ],
        ],

        'ACT' => [
            'act_contract' => [
                'label' => 'Draft contract',
                'about' => 'A draft contract must be available to buyers before you advertise.',
                'who' => 'conveyancer',
                'when' => 'before_marketing',
                'consequence' => 'Advertising without the required documents is an offence for the seller and agent.',
                'document' => true,
                'kind' => 'contract',
                'gate' => 'live',
                'applies' => 'all',
                'source' => 'Civil Law (Sale of Residential Property) Act 2003 s9',
                'checked' => '2026-12-09',
            ],
            'act_building_enquiry' => [
                'label' => 'Building conveyancing enquiry documents',
                'about' => 'Building records for the property from the ACT Government (approved plans and certificates).',
                'who' => 'conveyancer',
                'when' => 'before_marketing',
                'consequence' => 'A required document: advertising without it is an offence.',
                'document' => true,
                'kind' => 'certificate',
                'gate' => 'live',
                'applies' => 'built',
                'source' => 'Civil Law (Sale of Residential Property) Act 2003 s9(1)(h)(i)',
                'checked' => '2026-12-09',
            ],
            'act_building_report' => [
                'label' => 'Building and compliance inspection report',
                'about' => 'From an inspection no more than 3 months before the property is first advertised. If you have had 2 or more reports in the last 6 months, include each one.',
                'who' => 'inspector',
                'when' => 'before_marketing',
                'consequence' => 'A required document: advertising without it is an offence. The buyer repays its cost at settlement.',
                'document' => true,
                'kind' => 'building_report',
                'gate' => 'live',
                'applies' => 'built',
                'max_age_days' => 92,
                'source' => 'Civil Law (Sale of Residential Property) Act 2003 s9(1)(h)(iii)',
                'checked' => '2026-12-09',
            ],
            'act_pest_report' => [
                'label' => 'Pest inspection report',
                'about' => 'Needed if anyone has lived in the home, from an inspection no more than 3 months before it is first advertised.',
                'who' => 'inspector',
                'when' => 'before_marketing',
                'consequence' => 'A required document: advertising without it is an offence.',
                'document' => true,
                'kind' => 'pest_report',
                'gate' => 'live',
                'applies' => 'built',
                'optional' => true,
                'max_age_days' => 92,
                'source' => 'Civil Law (Sale of Residential Property) Act 2003 s9(1)(h)(iv)',
                'checked' => '2026-12-09',
            ],
            'act_eer' => [
                'label' => 'Energy efficiency rating statement',
                'about' => 'An energy efficiency rating from an accredited assessor. The rating must also appear in every advertisement, so add it to your listing.',
                'who' => 'assessor',
                'when' => 'before_marketing',
                'consequence' => 'Advertising without the rating is an offence.',
                'document' => true,
                'kind' => 'eer',
                'gate' => 'live',
                'applies' => 'built',
                'field' => 'energy_rating',
                'source' => 'Civil Law (Sale of Residential Property) Act 2003 ss22-23',
                'checked' => '2026-12-09',
            ],
        ],

        'WA' => [
            'wa_offer_acceptance' => [
                'label' => 'Offer and Acceptance',
                'about' => ('In WA a buyer usually offers by signing the Offer and Acceptance form with the Joint Form of General Conditions. It binds both of you once you sign and the buyer is told. Your settlement agent can prepare it; '.env('SOLDLY_BRAND_NAME', 'Soldly').' fills in the agreed terms and handles the signing.'),
                'who' => 'settlement_agent',
                'when' => 'before_signing',
                'consequence' => 'There is no cooling-off in WA unless the contract includes one, so check the terms before you sign.',
                'document' => true,
                'kind' => 'offer_acceptance',
                'gate' => null,
                'applies' => 'all',
                'source' => 'WA Consumer Protection, sale by offer and acceptance',
                'checked' => '2026-12-09',
            ],
            'wa_strata' => [
                'label' => 'Strata disclosure',
                'about' => 'For a strata lot, the buyer must be given the strata company\'s details, by-laws, budgets and the other information the Strata Titles Act requires before they sign.',
                'who' => 'settlement_agent',
                'when' => 'before_signing',
                'consequence' => 'If it is missing the buyer may be able to end the contract before settlement.',
                'document' => true,
                'kind' => 'strata_report',
                'gate' => null,
                'applies' => 'strata',
                'source' => 'Strata Titles Act 1985 (WA) s156',
                'checked' => '2026-12-09',
            ],
        ],

        'TAS' => [
            'tas_contract' => [
                'label' => 'Contract of sale',
                'about' => 'There is no vendor statement in Tasmania, but you must not hide material facts. Your lawyer or conveyancer must be based in Tasmania.',
                'who' => 'conveyancer',
                'when' => 'before_signing',
                'consequence' => 'Without a contract there is nothing for a buyer to sign.',
                'document' => true,
                'kind' => 'contract',
                'gate' => null,
                'applies' => 'all',
                'source' => 'Consumer, Building and Occupational Services Tasmania',
                'checked' => '2026-12-09',
            ],
        ],

        'NT' => [
            'nt_contract' => [
                'label' => 'Contract of sale',
                'about' => 'The contract records any contamination or drug premises order you know of. Buyers usually have 4 business days to cool off.',
                'who' => 'conveyancer',
                'when' => 'before_signing',
                'consequence' => 'Without a contract there is nothing for a buyer to sign.',
                'document' => true,
                'kind' => 'contract',
                'gate' => null,
                'applies' => 'all',
                'source' => 'Sale of Land (Rights and Duties of Parties) Act 2010 (NT)',
                'checked' => '2026-12-09',
            ],
            'nt_building_report' => [
                'label' => 'Building report or certificate',
                'about' => 'Commonly given with the contract: a building inspection report or a certificate that the buildings comply.',
                'who' => 'inspector',
                'when' => 'before_signing',
                'consequence' => 'Not required by law, but buyers and their lenders often ask for it.',
                'document' => true,
                'kind' => 'building_report',
                'gate' => null,
                'applies' => 'built',
                'optional' => true,
                'source' => 'Northern Territory conveyancing practice',
                'checked' => '2026-12-09',
            ],
        ],
    ],

    /* The vault: what may be uploaded, and how big. */
    'vault' => [
        'disk' => env('DOCUMENTS_DISK', 'local'),
        'max_kb' => 20480,
        'mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'docx'],
        'clamd' => env('CLAMD_SOCKET'),
    ],
];
