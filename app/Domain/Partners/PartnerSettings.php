<?php

namespace App\Domain\Partners;

use App\Domain\Shared\Settings\Settings;

/**
 * HQ's referral programme settings (Sprint 40, owner decisions 15 Dec 2026): one level; a rate each
 * for agencies, agents and outside partners; commission for the life of the subscription unless HQ
 * sets a term; payouts as HQ configures them.
 */
class PartnerSettings
{
    public const KEY = 'partners.config';

    public const DEFAULTS = [
        'enabled' => true,
        'rates' => ['agency' => 20.0, 'agent' => 20.0, 'partner' => 20.0], // percent of each monthly fee before GST
        'term_months' => null, // null: for as long as the agency pays
        'cookie_days' => 90,
        'hold_days' => 30, // commission waits this long after the payment, for refunds and chargebacks
        'min_payout_cents' => 5000,
        'frequency' => 'monthly', // monthly or weekly
        'payout_day' => 15, // day of the month (monthly) or 1-7 Monday to Sunday (weekly)
        'method' => 'stripe', // stripe or bank
        'auto_approve' => false,
        'agent_leaderboard' => false, // agents see a leaderboard of their agency's agents
    ];

    public function __construct(private readonly Settings $settings) {}

    /** @return array{enabled: bool, rates: array{agency: float, agent: float, partner: float}, term_months: int|null, cookie_days: int, hold_days: int, min_payout_cents: int, frequency: string, payout_day: int, method: string, auto_approve: bool, agent_leaderboard: bool} */
    public function all(): array
    {
        $set = (array) $this->settings->get(self::KEY, []);
        $c = [...self::DEFAULTS, ...$set];
        $rates = [...self::DEFAULTS['rates'], ...(array) ($set['rates'] ?? [])];

        return [
            'enabled' => (bool) $c['enabled'],
            'rates' => ['agency' => (float) $rates['agency'], 'agent' => (float) $rates['agent'], 'partner' => (float) $rates['partner']],
            'term_months' => $c['term_months'] === null || $c['term_months'] === '' ? null : max(1, (int) $c['term_months']),
            'cookie_days' => max(1, (int) $c['cookie_days']),
            'hold_days' => max(0, (int) $c['hold_days']),
            'min_payout_cents' => max(0, (int) $c['min_payout_cents']),
            'frequency' => $c['frequency'] === 'weekly' ? 'weekly' : 'monthly',
            'payout_day' => max(1, min(28, (int) $c['payout_day'])),
            'method' => $c['method'] === 'bank' ? 'bank' : 'stripe',
            'auto_approve' => (bool) $c['auto_approve'],
            'agent_leaderboard' => (bool) $c['agent_leaderboard'],
        ];
    }

    /** @param  array<string, mixed>  $values */
    public function save(array $values): void
    {
        $this->settings->set(self::KEY, array_intersect_key([...$this->all(), ...$values], self::DEFAULTS));
    }
}
