<?php

return [

    /*
    | First super admin, created by the database seeder. They must set up two-step
    | login on first sign-in. Leave the password empty to generate a random one.
    */
    'admin' => [
        'email' => env('SOLDLY_ADMIN_EMAIL', 'admin@soldly.test'),
        'password' => env('SOLDLY_ADMIN_PASSWORD'),
    ],

    /*
    | Seed the demo agency, team, sellers, buyer and listings from the approved mockups.
    */
    'demo_data' => (bool) env('SOLDLY_DEMO_DATA', false),

    // Sprint 49.6: a cell made for load testing (soldly:loadtest:seed fills it). Never on a live cell.
    'loadtest' => (bool) env('SOLDLY_LOADTEST', false),

    /*
    | Demo mode for the prospect test site (Sprint 14.6). Captures every email, text, WhatsApp,
    | portal, CRM, calendar, feed and payment call instead of sending it, adds one-click sign-in
    | and a banner, uses sample AI answers when Bedrock isn't set up, and resets nightly.
    | Refuses to run with APP_ENV=production unless explicitly allowed.
    */
    'demo' => [
        'enabled' => (bool) env('SOLDLY_DEMO', false),
        'allowed_in_production' => (bool) env('SOLDLY_DEMO_ALLOWED_IN_PRODUCTION', false),
        // Web requests that may leave the demo. Stripe only with test keys (checked in code).
        // Sprint 53.1 (owner, 22 Dec 2026): emails really go out through the site's mailer (Brevo) while everything
        // else stays captured, so testers get sign-up codes and alerts. Made-up .test addresses are still only captured.
        'real_email' => (bool) env('SOLDLY_DEMO_REAL_EMAIL', false),
        // Sprint 53.2: the email code 123456 is accepted on the test site; the automated tests switch it on too.
        'test_email_code' => (bool) env('SOLDLY_TEST_EMAIL_CODE', false),
        'allow_hosts' => array_values(array_filter(explode(',', (string) env('SOLDLY_DEMO_ALLOW_HOSTS', '')))),
        'password' => env('SOLDLY_DEMO_PASSWORD', 'demo-password'),
        // Test site only: staff sign in with this fixed six-digit code instead of an authenticator
        // app (Sprint 19.1). Ignored unless demo mode is on.
        'test_two_factor_code' => env('SOLDLY_TEST_TWO_FACTOR_CODE'),
        // The 3am rebuild (Sprint 27.2): set SOLDLY_DEMO_NIGHTLY_RESET=false to keep the team's test
        // data while they test on the demo site.
        'nightly_reset' => (bool) env('SOLDLY_DEMO_NIGHTLY_RESET', true),
        // Sprint 52.5 (owner, 21 Dec 2026: "delete Northbank, keep only HQ"): false keeps demo mode's safety (nothing
        // is really sent, the test two-step code) but builds no demo agencies: no Northbank or Geelong, no nightly
        // rebuild, and deploys don't add them back. Testers start from an empty site with head office only.
        'world' => (bool) env('SOLDLY_DEMO_WORLD', true),
    ],

    /*
    | Where enquiries from the public site are sent.
    */
    'contact' => [
        'enquiries_email' => env('SOLDLY_ENQUIRIES_EMAIL', 'hello@soldly.test'),
        'support_email' => env('SOLDLY_SUPPORT_EMAIL', 'help@soldly.test'),
        'privacy_email' => env('SOLDLY_PRIVACY_EMAIL', 'privacy@soldly.test'),
    ],

    /*
    | The business that operates SoldSolo, shown in the legal pages. Set legal.reviewed=true
    | once a lawyer has approved the privacy policy, terms and collection notice; until then
    | those pages show a "draft" notice.
    */
    // Operations (Sprint 22.3): where the nightly backup writes its result, and who is emailed
    // when something breaks (errors are sent at most once an hour each).
    'backups' => [
        'status_file' => env('BACKUP_STATUS_FILE', '/backups/last-backup.json'),
        // Set when backups are copied off the droplet (read by soldly:launch:check).
        'offsite_bucket' => env('BACKUP_S3_BUCKET'),
    ],
    // Beta (Sprint 22.4): a "Feedback" button on every signed-in page.
    'beta' => [
        'feedback' => (bool) env('SOLDLY_BETA_FEEDBACK', false),
    ],
    'alerts' => [
        'email' => env('SOLDLY_ALERTS_EMAIL'),
        'enabled' => (bool) env('SOLDLY_ALERTS_ENABLED', env('APP_ENV') === 'production'),
    ],

    /*
    | Sprint 62: security hardening. Uploads are always checked; ClamAV scans them (and the document
    | vault) when CLAMD_SOCKET is set (compose profile "antivirus"). Cloudflare is set up at go-live.
    */
    'security' => [
        'clamd_timeout' => (int) env('SOLDLY_CLAMD_TIMEOUT', 30),
        // clamd's own limit (StreamMaxLength, 25M by default); bigger files (mostly video) get the built-in checks only.
        'clamd_max_bytes' => (int) env('SOLDLY_CLAMD_MAX_BYTES', 25 * 1024 * 1024),
        'virus_scan_fail_open' => (bool) env('SOLDLY_VIRUS_SCAN_FAIL_OPEN', false),
        'cloudflare' => (bool) env('SOLDLY_BEHIND_CLOUDFLARE', false),
    ],

    'legal' => [
        'entity_name' => env('SOLDLY_LEGAL_ENTITY', 'the operator of '.env('SOLDLY_BRAND_NAME', 'Soldly')),
        'abn' => env('SOLDLY_ABN'),
        'reviewed' => (bool) env('SOLDLY_LEGAL_REVIEWED', false),
        /** Registered for GST: invoices are tax invoices showing GST. */
        'gst_registered' => (bool) env('SOLDLY_GST_REGISTERED', true),
        'updated' => '21 December 2026', // AI and voice processing overseas named (Sprint 50.13)
    ],

    /*
    | Seller payments. Afterpay lists services as a restricted category: switch it on only
    | once Stripe has approved Afterpay for the account(s) taking payments.
    */
    'payments' => [
        'afterpay' => (bool) env('SOLDLY_AFTERPAY_ENABLED', false),
    ],

    /*
    | Host names. The platform domain serves SoldSolo for agencies and the back offices. The
    | house domain serves SoldSolo's own storefront (consumer brand, chosen during testing).
    | Agency storefronts are served on <slug>.<storefront base> or their own domain.
    */
    /*
    | Listings API versions (Sprint 13.2): v1 stays unchanged and supported for 12 months after
    | v2 goes live, with Deprecation and Sunset headers and monthly reminders to partners.
    */
    'api' => [
        'v2_launched' => env('SOLDLY_API_V2_LAUNCHED', '2027-01-31'),
        'v1_sunset' => env('SOLDLY_API_V1_SUNSET', '2028-01-31'),
    ],

    /*
    | Proxies whose X-Forwarded-* headers are trusted (Sprint 18.7): "*" behind the Docker edge
    | server, where only Caddy can reach the app; a comma-separated list of addresses otherwise.
    */
    'trusted_proxies' => env('TRUSTED_PROXIES', ''),

    /*
    | The brand people see (Sprint 19.2): page titles, emails, footers and invoices. Code and
    | command names keep "soldly"; only what people read uses this name.
    */
    'brand' => [
        'name' => env('SOLDLY_BRAND_NAME', 'Soldly'), // owner, 14 December 2026; set in .env
        /* The public domain named in copy and instructions (Sprint 32.3): soldly.com.au after the move. */
        'domain' => env('SOLDLY_BRAND_DOMAIN', 'soldsolo.com.au'),
        'tagline' => env('SOLDLY_BRAND_TAGLINE', 'Private sale, made professional.'),
    ],

    /*
    | Every Australian suburb (Sprint 29.9). The default list is Matthew Proctor's Australian
    | Postcodes, which its author describes as public domain (no promise of accuracy). Loaded on
    | deploy when the table is short; HQ can refresh it in Admin, Platform, Suburbs.
    */
    'suburbs' => [
        'source_url' => env('SOLDLY_SUBURBS_SOURCE_URL', 'https://www.matthewproctor.com/Content/postcodes/australian_postcodes.csv'),
    ],

    'domains' => [
        'platform' => env('SOLDLY_PLATFORM_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST) ?: 'localhost'),
        'platform_aliases' => array_values(array_filter(explode(',', (string) env('SOLDLY_PLATFORM_ALIASES', '127.0.0.1')))),
        'house' => env('SOLDLY_HOUSE_DOMAIN', 'homes.soldly.test'),
        'storefront_base' => env('SOLDLY_STOREFRONT_BASE_DOMAIN', 'stores.soldly.test'),
        /* The developer portal (Sprint 13.1): its own host and its own sign-in cookie. */
        'developers' => env('SOLDLY_DEVELOPERS_DOMAIN', 'developers.soldly.test'),
        /* Old addresses that redirect to the new ones after the move to soldly.com.au (Sprint 32.3). */
        'legacy_hosts' => env('SOLDLY_LEGACY_HOSTS', ''),
        /*
        | Agencies' own domains (Sprint 12.4). www points by CNAME to the edge host; the bare
        | domain by A records to the edge servers in Sydney (Caddy with on-demand certificates).
        | Caddy asks /internal/tls/allow?key=…&domain=… before issuing; the key must match.
        */
        'edge_host' => env('SOLDLY_EDGE_HOST', 'edge.soldly.test'),
        'edge_ips' => array_values(array_filter(explode(',', (string) env('SOLDLY_EDGE_IPS', '203.0.113.10,203.0.113.11')))),
        'tls_ask_key' => env('SOLDLY_TLS_ASK_KEY'),
        /** How long a new domain is checked every few minutes before the agency is asked to look again. */
        'pending_days' => 7,
    ],

    /*
    | Agencies' own sending domains (Sprint 12.4), verified with Amazon SES Easy DKIM in Sydney.
    */
    'email_domains' => [
        'region' => env('SOLDLY_SES_REGION', 'ap-southeast-2'),
        'key' => env('SOLDLY_SES_KEY', env('AWS_ACCESS_KEY_ID')),
        'secret' => env('SOLDLY_SES_SECRET', env('AWS_SECRET_ACCESS_KEY')),
    ],

    /*
    | SoldSolo's own storefront. The consumer brand name is a placeholder until it is chosen.
    */
    /*
    | HQ's own private sales to home owners (Sprint 52.1). Off: Soldly is SaaS for agencies only, the house
    | storefront's selling pages send owners to the main site's "sell with a local agency" page, and no new HQ
    | seller orders or package credits can be bought. Paid orders, listings and credits keep working.
    | On by default (owner, 29 Dec 2026, Sprint 70.6): the main site serves agencies, solo agents and private
    | sellers. HQ can still close it from the Private selling desk.
    */
    // Sprint 70.13: one sign-in across the platform's subdomains (Soldly Homes and agency websites). Off: one per site.
    'shared_sign_in' => (bool) env('SOLDLY_SHARED_SIGN_IN', true),

    // Sprint 71.3 (Wes's minutes, 31 Dec 2026): portals in every private seller's package, and the extra portals they
    // can add at a price from HQ's table (Admin, Private selling, Packages and lead fee).
    'private_portals' => [
        'included' => ['socialrealestate', 'rea', 'realcommercial'],
        'optional' => ['domain', 'homely', 'allhomes', 'view', 'commercialrealestate'],
    ],

    'hq_private_sales' => (bool) env('SOLDLY_HQ_PRIVATE_SALES', true),

    'house' => [
        'name' => env('SOLDLY_HOUSE_NAME', env('SOLDLY_BRAND_NAME', 'Soldly').' Homes'),
        'tagline' => env('SOLDLY_HOUSE_TAGLINE', 'Sell your home yourself. Never sell it alone.'),
    ],

    /*
    | Official profiles for structured data (sameAs), comma separated, e.g. LinkedIn, Facebook.
    */
    'same_as' => array_values(array_filter(explode(',', (string) env('SOLDLY_SAME_AS', '')))),

];
