<?php

/*
| Defaults for platform settings. The super admin can override these in the back office
| (stored in platform_settings). Never put secrets here.
*/

return [

    'results' => [
        /** Published results and verified reviews (Sprint 17.2). Nothing shows below this many sales. */
        'min_sales' => 5,
        /** "Sold within" this many days counts as on time. */
        'expected_days' => 60,
        /** Commission saved for private sales: this rate of the price, plus typical marketing. */
        'commission_rate' => 0.022,
        'marketing_cents' => 400000,
        /** Ask buyers for a review too, as well as sellers. */
        'ask_buyers' => true,
    ],

    'contracts' => [
        /** The partner conveyancing firm for the contract bundle (Sprint 17.1). No email: "available soon". */
        'partner_name' => env('CONTRACT_PARTNER_NAME', 'Wes Gelong'),
        'partner_email' => env('CONTRACT_PARTNER_EMAIL'),
        /** Fixed bundle prices including GST, in cents, by state. */
        'prices_cents' => ['NSW' => 66000, 'ACT' => 79000, 'VIC' => 79000, 'QLD' => 69000, 'SA' => 69000, 'WA' => 39000, 'TAS' => 59000, 'NT' => 59000],
    ],

    'mcp' => [
        /** SoldSolo homes in ChatGPT, Claude and other AI assistants, through /mcp (Sprint 16.3). */
        'enabled' => true,
    ],

    'savings' => [
        /** Typical agent commission used by the savings calculator (2.5%). */
        'commission_rate' => 0.025,
        /** Seller package the calculator compares against. */
        'compare_package' => 'plus',
        /** Starting sale price on the slider, in dollars. */
        'default_price' => 850000,
    ],

    'sre' => [
        /** socialrealestate.ai members (paid SRE plan): percent off agency subscriptions. */
        'agency_discount_percent' => 20,
        /** ...and percent off seller packages on SoldSolo's own storefront. */
        'seller_discount_percent' => 15,
    ],

    'messaging' => [
        /** SMS and WhatsApp messages included each month, by agency plan. */
        'allowance' => ['starter' => 500, 'pro' => 2000, 'network' => 5000],
        /** Price per message (each SMS part) beyond the allowance, in cents including GST. */
        'overage_cents' => ['sms' => 8, 'whatsapp' => 10],
        /** Fair-use cap on messages for one private sale (included in the seller's package). */
        'seller_cap' => 300,
    ],

    'id_checks' => [
        /** Buyer ID checks (bank or document) included each month, by agency plan with the offers room. */
        'allowance' => ['starter' => 0, 'pro' => 20, 'network' => 60],
        /** Price per check beyond the allowance, in cents including GST. */
        'overage_cents' => 250,
    ],

    'esign' => [
        /** Documents sent for electronic signing each month, by agency plan. Starter pays for each one. */
        'allowance' => ['starter' => 0, 'pro' => 20, 'network' => 60],
        /** Price per document beyond the allowance, in cents including GST. */
        'overage_cents' => 990,
        /** Seller packages with e-signing included; other sellers buy the "e-signing" add-on. */
        'seller_packages' => ['plus', 'assisted'],
    ],

    'agencies' => [
        /** Real partner agencies are shown on the home page once at least this many are active. */
        'min_to_show' => 3,
    ],

];
