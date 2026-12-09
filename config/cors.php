<?php

/*
| Cross-origin requests. The Listings API answers any origin (partners call it from their own
| servers and apps). The website widget (api/widget/*) is left out on purpose: WidgetAccess
| answers only the sites listed on the agency's widget key (Sprint 13.4).
*/
return [
    'paths' => ['api/v1/*', 'api/v2/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    'allowed_origins' => ['*'],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => ['ETag', 'RateLimit-Limit', 'RateLimit-Remaining', 'RateLimit-Reset', 'Deprecation', 'Sunset'],
    'max_age' => 0,
    'supports_credentials' => false,
];
