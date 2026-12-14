import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

let gstPercent = 0;
vi.mock('@/hooks/use-gst-percent', () => ({ useGstPercent: () => gstPercent }));

import { PriceCalculator } from './price-calculator';

const plans = [
    { slug: 'pro', name: 'Pro', monthly_price_cents: 22900, yearly_price_cents: 229000 },
    {
        slug: 'team',
        name: 'Team',
        monthly_price_cents: 19900,
        yearly_price_cents: 199000,
        pricing_model: 'per_agency' as const,
        included_agents: 3,
        extra_agent_monthly_cents: 2900,
        sre_feed_monthly_cents: 5000,
    },
];

describe('PriceCalculator (Sprint 30.1)', () => {
    it('works out the price as agents and the SRE feed change', () => {
        render(<PriceCalculator plans={plans} />);
        expect(screen.getByLabelText('Plan')).toHaveValue('team');
        fireEvent.change(screen.getByLabelText('Agents with a website'), { target: { value: '5' } });
        expect(screen.getByRole('row', { name: /Extra agents\s*× 2/ })).toHaveTextContent('$58');
        fireEvent.click(screen.getByLabelText('Also send our listings to socialrealestate.ai'));
        expect(screen.getByRole('row', { name: /Total a month/ })).toHaveTextContent('$307');
    });

    it('adds GST on top when HQ charges it (Sprint 38.4)', () => {
        gstPercent = 10;
        render(
            <PriceCalculator
                plans={[
                    {
                        slug: 'starter',
                        name: 'Starter',
                        monthly_price_cents: 5000,
                        yearly_price_cents: 50000,
                        pricing_model: 'per_agency',
                        included_agents: 0,
                        extra_agent_monthly_cents: 9900,
                    },
                ]}
            />,
        );
        expect(screen.getByRole('row', { name: /Subtotal/ })).toHaveTextContent('$149');
        expect(screen.getByRole('row', { name: /GST \(10%\)/ })).toHaveTextContent('$14.90');
        expect(screen.getByRole('row', { name: /Total a month, including GST/ })).toHaveTextContent('$163.90');
        gstPercent = 0;
    });
});
