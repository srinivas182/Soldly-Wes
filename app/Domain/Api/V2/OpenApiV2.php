<?php

namespace App\Domain\Api\V2;

use App\Domain\Api\ApiScopes;
use App\Support\Brand;

/**
 * The OpenAPI 3.1 document for API v2 (Sprint 13.2), built from one definition here and written
 * to resources/api/openapi-v2.yaml by `php artisan soldly:openapi`. A test fails if the file
 * differs from what this builds, or if a v2 route is missing from it, so the docs can't drift.
 */
final class OpenApiV2
{
    /** path => method => [summary, scope|null, query params, body schema|null, success status, description] */
    private const OPERATIONS = [
        '/oauth/token' => ['post' => ['Get an access token (client credentials for the sandbox, authorisation code or refresh token for agencies)', null, [], 'TokenRequest', '200', 'Send your client ID and secret with HTTP Basic or in the body.']],
        '/oauth/revoke' => ['post' => ['End a connection (RFC 7009)', null, [], 'RevokeRequest', '200', 'Send a refresh or access token of the connection. Answers 200 even when the token is unknown.']],
        '/listings' => ['get' => ['List listings as buyers see them', 'listings:read', ['status', 'listing_type', 'category', 'suburb', 'updated_since', 'fields', 'limit', 'cursor'], null, '200', 'Live, under offer, sold and leased listings, oldest first, in pages. status=all adds off-market and withdrawn listings; reading all of them from the start is allowed once every 5 minutes (429 full_sync_too_soon).']],
        '/listings/{id}' => ['get' => ['One listing', 'listings:read', ['fields'], null, '200', 'Answers 410 with the status when the listing has left the market.']],
        '/listings/{id}/portal-status' => ['post' => ['Report the listing’s status on your own site (portals only)', 'listings:status', [], 'PortalStatus', '200', '']],
        '/sold' => ['get' => ['Recent sales', 'listings:sold', ['months', 'suburb', 'limit', 'cursor'], null, '200', 'Sold prices only where the seller agreed to show them; the street only where the vendor agreed.']],
        '/enquiries' => [
            'get' => ['Enquiries about the agency’s listings', 'enquiries:read', ['since', 'listing_id', 'limit', 'cursor'], null, '200', 'Includes the buyer’s contact details: use them only for this agency.'],
            'post' => ['Send an enquiry from your own form', 'enquiries:write', [], 'EnquiryRequest', '201', 'Goes to the agency’s inbox like an enquiry on {brand}. Send marketing_consent only if your form asked, with its exact wording. Use an Idempotency-Key.'],
        ],
        '/enquiries/{id}' => ['get' => ['One enquiry', 'enquiries:read', [], null, '200', '']],
        '/inspections' => ['get' => ['Open homes and inspections from now on', 'inspections:read', ['listing_id', 'from', 'limit', 'cursor'], null, '200', '']],
        '/inspections/{id}' => ['get' => ['One inspection, with places left', 'inspections:read', [], null, '200', '']],
        '/inspections/{id}/bookings' => ['post' => ['Book someone into an inspection', 'inspections:book', [], 'BookingRequest', '201', 'Answers 409 when it is full or over. Use an Idempotency-Key.']],
        '/bookings/{id}' => [
            'get' => ['A booking you made', 'inspections:book', [], null, '200', ''],
            'delete' => ['Cancel a booking you made', 'inspections:book', [], null, '200', ''],
        ],
        '/agents' => ['get' => ['The agency’s agents shown on its website', 'agency:read', [], null, '200', '']],
        '/offices' => ['get' => ['The agency’s offices', 'agency:read', [], null, '200', '']],
        '/contacts/consent' => ['get' => ['Check one person’s marketing consent', 'contacts:consent', ['email'], null, '200', 'Never a list: one email at a time.']],
        '/contacts/unsubscribe' => ['post' => ['Record an unsubscribe', 'contacts:consent', [], 'Unsubscribe', '200', 'Stops all marketing from the agency to this person at once.']],
        '/site' => ['get' => ['Which site is each listing’s main address', 'agency:read', [], null, '200', 'For plugins: point search engines to the main address so a listing is never marked as a copy.']],
        '/webhooks' => ['post' => ['Register your webhook address', 'webhooks', [], 'WebhookRequest', '201', 'Replaces any address you registered before. The signing secret is returned once.']],
        '/changes' => ['get' => ['Every change, in order, from a cursor', 'changes', ['since', 'limit', 'resource'], null, '200', 'Catch up after downtime. Cursors last 30 days (410 cursor_expired after that).']],
    ];

    private const PARAMS = [
        'status' => ['string', 'active, under_offer, sold, leased, or all (adds off_market and withdrawn)'], 'listing_type' => ['string', 'sale or rental'], 'category' => ['string', 'residential, land, rural, commercial or business'],
        'suburb' => ['string', 'Suburb name'], 'updated_since' => ['string', 'ISO 8601 date-time'], 'fields' => ['string', 'Comma-separated top-level fields to return, e.g. id,price,address'],
        'limit' => ['integer', 'Page size (default 50, at most 100)'], 'cursor' => ['string', 'next_cursor from the previous page'], 'months' => ['integer', 'How far back (default 12)'],
        'since' => ['string', 'A cursor (changes) or an ISO 8601 date-time (enquiries)'], 'listing_id' => ['string', 'A listing id'], 'from' => ['string', 'ISO 8601 date-time (default now)'],
        'resource' => ['string', 'listing, enquiry, inspection, booking or agent'], 'email' => ['string', 'The person’s email address'],
    ];

    /**
     * @return array<string, mixed>
     */
    public static function document(): array
    {
        $paths = [];
        foreach (self::OPERATIONS as $path => $methods) {
            foreach ($methods as $method => [$summary, $scope, $params, $body, $status, $description]) {
                $description = Brand::text($description); // Sprint 37.1
                $parameters = [];
                if (str_contains($path, '{id}')) {
                    $parameters[] = ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']];
                }
                foreach ($params as $p) {
                    $parameters[] = ['name' => $p, 'in' => 'query', 'required' => $p === 'email', 'description' => self::PARAMS[$p][1], 'schema' => ['type' => self::PARAMS[$p][0]]];
                }
                if (in_array($method, ['post'], true) && ! in_array($path, ['/oauth/token', '/oauth/revoke'], true)) {
                    $parameters[] = ['name' => 'Idempotency-Key', 'in' => 'header', 'required' => false, 'description' => 'Retry safely: the same key and body return the first answer for 24 hours', 'schema' => ['type' => 'string']];
                }
                $op = array_filter([
                    'operationId' => $method.str_replace(['/', '{', '}'], ['_', '', ''], $path),
                    'summary' => $summary,
                    'description' => $description !== '' ? $description : null,
                    'security' => $scope === null ? [] : [['oauth' => [$scope]]],
                    'parameters' => $parameters !== [] ? $parameters : null,
                    'requestBody' => $body !== null ? ['required' => true, 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/'.$body]]]] : null,
                    'responses' => [
                        $status => ['description' => 'Done', 'content' => ['application/json' => ['schema' => ['type' => 'object']]]],
                        '401' => ['$ref' => '#/components/responses/Problem'],
                        '403' => ['$ref' => '#/components/responses/Problem'],
                        '404' => ['$ref' => '#/components/responses/Problem'],
                        '422' => ['$ref' => '#/components/responses/Problem'],
                        '429' => ['$ref' => '#/components/responses/Problem'],
                    ],
                ], fn ($v) => $v !== null);
                $paths[$path][$method] = $op;
            }
        }

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => Brand::name().' Listings API',
                'version' => '2.0.0',
                'description' => "Listings, sold results, enquiries, inspections and bookings, agents and offices for the agencies that approved your app.\nEach agency chooses what you can do and can switch you off at any time. Errors are RFC 9457 problem details.\nReads carry an ETag (send If-None-Match). Limits by the agency's plan: Starter 60, Pro 300, Network 1,000 calls a minute (RateLimit-* headers).",
            ],
            'servers' => [['url' => 'https://'.Brand::domain().'/api/v2']],
            'security' => [['oauth' => []]],
            'paths' => $paths,
            'components' => [
                'securitySchemes' => ['oauth' => ['type' => 'oauth2', 'flows' => [
                    'authorizationCode' => ['authorizationUrl' => 'https://'.Brand::domain().'/oauth/authorize', 'tokenUrl' => '/api/v2/oauth/token', 'refreshUrl' => '/api/v2/oauth/token', 'scopes' => ApiScopes::LABELS],
                    'clientCredentials' => ['tokenUrl' => '/api/v2/oauth/token', 'scopes' => ApiScopes::LABELS],
                ]]],
                'responses' => ['Problem' => ['description' => 'Problem details', 'content' => ['application/problem+json' => ['schema' => ['$ref' => '#/components/schemas/Problem']]]]],
                'schemas' => [
                    'Problem' => ['type' => 'object', 'required' => ['type', 'title', 'status', 'code', 'detail'], 'properties' => [
                        'type' => ['type' => 'string'], 'title' => ['type' => 'string'], 'status' => ['type' => 'integer'], 'code' => ['type' => 'string'], 'detail' => ['type' => 'string'], 'errors' => ['type' => 'object'],
                    ]],
                    'TokenRequest' => ['type' => 'object', 'required' => ['grant_type'], 'properties' => [
                        'grant_type' => ['type' => 'string', 'enum' => ['client_credentials', 'authorization_code', 'refresh_token']], 'code' => ['type' => 'string'], 'redirect_uri' => ['type' => 'string'],
                        'code_verifier' => ['type' => 'string'], 'refresh_token' => ['type' => 'string'], 'scope' => ['type' => 'string'],
                    ]],
                    'EnquiryRequest' => ['type' => 'object', 'required' => ['listing_id', 'name', 'email'], 'properties' => [
                        'listing_id' => ['type' => 'string'], 'name' => ['type' => 'string'], 'email' => ['type' => 'string', 'format' => 'email'], 'phone' => ['type' => 'string'],
                        'message' => ['type' => 'string'], 'wants_documents' => ['type' => 'boolean'],
                        'marketing_consent' => ['type' => 'object', 'properties' => ['given' => ['type' => 'boolean'], 'wording' => ['type' => 'string', 'description' => 'The exact words your form showed']]],
                    ]],
                    'BookingRequest' => ['type' => 'object', 'required' => ['name', 'email'], 'properties' => [
                        'name' => ['type' => 'string'], 'email' => ['type' => 'string', 'format' => 'email'], 'phone' => ['type' => 'string'], 'people' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 6],
                    ]],
                    'PortalStatus' => ['type' => 'object', 'required' => ['status'], 'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['accepted', 'draft', 'live', 'refused', 'removed']], 'reason' => ['type' => 'string'], 'ad_url' => ['type' => 'string'],
                    ]],
                    'RevokeRequest' => ['type' => 'object', 'required' => ['token'], 'properties' => ['token' => ['type' => 'string'], 'client_id' => ['type' => 'string'], 'client_secret' => ['type' => 'string']]],
                    'WebhookRequest' => ['type' => 'object', 'required' => ['url'], 'properties' => ['url' => ['type' => 'string', 'description' => 'A public https address'], 'events' => ['type' => 'array', 'items' => ['type' => 'string']]]],
                    'Unsubscribe' => ['type' => 'object', 'required' => ['email'], 'properties' => ['email' => ['type' => 'string', 'format' => 'email']]],
                ],
            ],
            'webhooks' => array_map(fn (string $scope) => ['post' => ['summary' => 'Needs '.$scope.' and webhooks', 'requestBody' => ['content' => ['application/json' => ['schema' => ['type' => 'object']]]], 'responses' => ['200' => ['description' => 'Any 2xx']]]], V2Events::TYPES),
        ];
    }

    /**
     * The paths (with {id}) the document covers, for the drift check.
     *
     * @return list<string>
     */
    public static function paths(): array
    {
        return array_keys(self::OPERATIONS);
    }
}
