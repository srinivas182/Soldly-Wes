<?php

namespace App\Domain\Api;

/**
 * Everything a partner can be allowed to do (Sprints 5.3 and 13), in plain words for the
 * agency's approval screen. Scopes in PERSONAL reach buyers' or contacts' details, so apps
 * asking for them are reviewed by SoldSolo before agencies can approve them (Sprint 13 decision 2).
 */
final class ApiScopes
{
    public const LABELS = [
        'listings:read' => 'Read listings as buyers see them',
        'listings:changes' => 'Read the change feed',
        'listings:sold' => 'See sold prices the seller agreed to show',
        'listings:status' => 'Report the listing’s status on the partner’s own site',
        'webhooks' => 'Receive webhooks',
        'agency:read' => 'Read the agency’s public team and office details',
        'inspections:read' => 'Read open homes and inspection times',
        'inspections:book' => 'Book people into inspections and cancel those bookings',
        'enquiries:read' => 'Read enquiries about the agency’s listings, with the buyer’s contact details',
        'enquiries:write' => 'Send enquiries from the partner’s own forms to the agency',
        'contacts:consent' => 'Check a contact’s marketing consent and record an unsubscribe',
        'changes' => 'Read the change feed for every resource above',
    ];

    /** Scopes only HQ's own partner clients get (never offered to agencies or in the public docs): socialrealestate.ai's referral links (Sprint 43.2). */
    public const INTERNAL = ['referrers'];

    /** Scopes that reach personal information. */
    public const PERSONAL = ['inspections:book', 'enquiries:read', 'enquiries:write', 'contacts:consent'];

    /**
     * @param  list<string>  $scopes
     * @return list<string>
     */
    public static function valid(array $scopes): array
    {
        return array_values(array_intersect(array_keys(self::LABELS), $scopes));
    }

    /**
     * @param  list<string>  $scopes
     * @return list<array{scope: string, label: string, personal: bool}>
     */
    public static function describe(array $scopes): array
    {
        return array_map(fn (string $s) => ['scope' => $s, 'label' => self::LABELS[$s], 'personal' => in_array($s, self::PERSONAL, true)], self::valid($scopes));
    }
}
