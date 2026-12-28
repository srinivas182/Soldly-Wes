import { render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@/hooks/use-gst-percent', () => ({ useGstPercent: () => 10 }));

import { type AgencyPlanData, PlanCards } from './price-cards';

const plan = (slug: string, name: string, agencyCents: number, agentCents: number, highlighted = false): AgencyPlanData => ({
    slug,
    name,
    summary: `${name} summary`,
    monthly_price_cents: agencyCents,
    yearly_price_cents: agencyCents * 10,
    features: ['Contacts, seller pipeline and a daily call list'],
    highlighted,
    ai_credits: 300,
    pricing_model: 'per_agency',
    included_agents: 0,
    extra_agent_monthly_cents: agentCents,
    extra_agent_yearly_cents: agentCents * 10,
});

describe('Plan cards on /pricing (Sprint 66.1, owner 28 Dec 2026)', () => {
    it('shows one total with the first agent included, so the plans no longer look the same price', () => {
        render(
            <PlanCards
                plans={[plan('starter', 'Starter', 10000, 9900), plan('pro', 'Pro', 10000, 14900, true), plan('network', 'Network', 10000, 24900)]}
            />,
        );
        const [starter, pro, network] = screen.getAllByRole('article');

        expect(within(starter).getByText('$199')).toBeInTheDocument();
        expect(within(pro).getByText('$249')).toBeInTheDocument();
        expect(within(network).getByText('$349')).toBeInTheDocument();
        expect(within(starter).getByText('Includes your first agent')).toBeInTheDocument();
        expect(within(starter).getByText('Extra agents $99 each a month')).toBeInTheDocument();
        expect(within(starter).getByText('Yearly: $1,990, plus $990 per extra agent + GST')).toBeInTheDocument();
        expect(within(network).getByText('Yearly: $3,490, plus $2,490 per extra agent + GST')).toBeInTheDocument();
        expect(within(pro).getByText('Recommended')).toBeInTheDocument();
        expect(within(starter).queryByText('Recommended')).not.toBeInTheDocument();
        expect(within(starter).getByText('300 AI credits a month, shared by the agency')).toBeInTheDocument();
        expect(within(pro).getByRole('link', { name: /Start my free trial/ })).toHaveAttribute('href', '/agencies/join?plan=pro');
    });
});
