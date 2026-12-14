<?php

namespace App\Domain\Agency\Move\Import;

use App\Support\Brand;

/** What to export from each old system, in plain words, and the email asking them for it (Sprint 34.2). */
final class VendorGuides
{
    /** @return list<string> */
    public static function for(string $vendor): array
    {
        $common = [
            'Contacts: export them all as CSV or Excel, with email, mobile, other phones, address, groups or categories, the agent who looks after them, and whether they agreed to marketing.',
            'Listings: export them as REAXML (the realestate.com.au format) or as a spreadsheet, including sold and leased ones.',
            'Notes and history: export the contact notes or activity list if your system offers it.',
        ];

        return match ($vendor) {
            'other' => [
                'Most systems export lists from their contact and property screens. If you can\'t find it, send your provider the email below.',
                ...$common,
            ],
            default => [
                'Your system can export these, or its support team can send them. If you\'re not sure where, send them the email below.',
                ...$common,
            ],
        };
    }

    /** @return array{subject: string, body: string} */
    public static function requestEmail(string $agency): array
    {
        return [
            'subject' => "{$agency}: full data export",
            'body' => implode("\n", [
                'Hello,',
                '',
                "{$agency} is moving to ".Brand::name().'. Please send us a full export of our data:',
                '',
                '1. All our contacts as a CSV or Excel file, with email, mobile, other phones, address, categories or groups, the agent who looks after each contact, the date added, notes, and whether each person agreed to marketing.',
                '2. All our listings in REAXML (or as a spreadsheet), including sold and leased ones, with photo links and the listing agents.',
                '3. Our contact notes and activity history, as a CSV or Excel file, with the contact\'s email or mobile on each row.',
                '',
                'Thank you.',
            ]),
        ];
    }
}
