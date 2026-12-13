import { describe, expect, it } from 'vitest';

import { priceUnit, quote } from './plan-pricing';

const fmt = (c: number) => `$${c / 100}`;

describe('plan pricing (Sprint 30.1)', () => {
    it('charges a flat plan once', () => {
        const q = quote({ name: 'Pro', monthly_price_cents: 22900, yearly_price_cents: 229000 }, 'month', 7, false);
        expect(q.total_cents).toBe(22900);
        expect(q.lines).toHaveLength(1);
    });

    it('charges a per-agent plan for each agent, at least one', () => {
        const plan = {
            name: 'Agent',
            monthly_price_cents: 4900,
            yearly_price_cents: 49000,
            pricing_model: 'per_agent' as const,
            sre_feed_monthly_cents: 1000,
        };
        expect(quote(plan, 'month', 0, false).total_cents).toBe(4900);
        expect(quote(plan, 'month', 3, false).total_cents).toBe(14700);
        expect(quote(plan, 'month', 3, true).total_cents).toBe(14700 + 3000);
        expect(priceUnit(plan, 'month', fmt)).toBe('per agent a month');
    });

    it('charges a per-agency plan with extra agents beyond those included', () => {
        const plan = {
            name: 'Team',
            monthly_price_cents: 19900,
            yearly_price_cents: 199000,
            pricing_model: 'per_agency' as const,
            included_agents: 3,
            extra_agent_monthly_cents: 2900,
            sre_feed_monthly_cents: 5000,
        };
        expect(quote(plan, 'month', 2, false).total_cents).toBe(19900);
        const q = quote(plan, 'month', 5, true);
        expect(q.lines.map((l) => [l.component, l.quantity])).toEqual([
            ['base', 1],
            ['extra_agent', 2],
            ['sre_feed', 1],
        ]);
        expect(q.total_cents).toBe(19900 + 5800 + 5000);
        expect(priceUnit(plan, 'month', fmt)).toBe('a month, 3 agents included, then $29 per extra agent');
    });
});
