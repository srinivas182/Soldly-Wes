import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
}));

import { agencyMonthly, AudienceJourney, AudienceTabs } from './audiences';

const starter = {
    name: 'Starter',
    monthly_price_cents: 10000,
    yearly_price_cents: 100000,
    pricing_model: 'per_agency' as const,
    included_agents: 0,
    extra_agent_monthly_cents: 9900,
    extra_agent_yearly_cents: 99000,
};

describe('Who are you? (Sprint 69.3)', () => {
    it('prices an agency the same way the pricing calculator does', () => {
        expect(agencyMonthly(starter, 3)).toBe(10000 + 3 * 9900);
    });

    it('answers each choice with something useful, and asks for no details', () => {
        render(
            <AudienceJourney
                name="Soldly"
                agencyPlan={starter}
                soloFromCents={6900}
                sellerFromCents={76450}
                siteBase="soldsolo.com.au"
                sellersOpen
            />,
        );

        expect(screen.getByText('$397')).toBeInTheDocument(); // three agents on Starter
        fireEvent.change(screen.getByLabelText('How many agents?'), { target: { value: '5' } });
        expect(screen.getByText('$595')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Start my free trial' })).toHaveAttribute('href', '/agencies/join');

        fireEvent.click(screen.getByRole('radio', { name: /agent on my own/ }));
        fireEvent.change(screen.getByLabelText('Your name'), { target: { value: 'Priya Shah' } });
        expect(screen.getByText('priya-shah.soldsolo.com.au')).toBeInTheDocument();
        expect(screen.getByText(/Plans from \$69 a month/)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'See solo agent plans' })).toHaveAttribute('href', '/pricing?for=agents');

        fireEvent.click(screen.getByRole('radio', { name: /selling my home/ }));
        expect(screen.getByText('$18,000')).toBeInTheDocument(); // 2% of $900,000
        expect(screen.getByRole('link', { name: 'See packages and prices' })).toHaveAttribute('href', '/pricing?for=sellers');
        expect(screen.queryByRole('textbox', { name: /email/i })).not.toBeInTheDocument();
    });

    it('leaves private sellers out while Soldly is not selling to them', () => {
        render(
            <AudienceJourney
                name="Soldly"
                agencyPlan={starter}
                soloFromCents={6900}
                sellerFromCents={null}
                siteBase="soldsolo.com.au"
                sellersOpen={false}
            />,
        );
        expect(screen.getAllByRole('radio')).toHaveLength(2);
        expect(screen.queryByRole('radio', { name: /selling my home/ })).not.toBeInTheDocument();
    });

    it('tabs link each audience to its own page and mark the current one', () => {
        render(<AudienceTabs current="agents" page="pricing" sellersOpen />);
        expect(screen.getByText('Solo agents', { selector: '[aria-current="page"]' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Private sellers' })).toHaveAttribute('href', '/pricing?for=sellers');
        expect(screen.getByRole('link', { name: 'Agencies' })).toHaveAttribute('href', '/pricing');
    });
});
