import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import Pricing from './pricing';
import Sell from './sell';
import SellItYourself from './sell-it-yourself';
import SellWay from './sell-way';
import Start from './start';

vi.mock('@inertiajs/react', async (orig) => ({
    ...(await orig<typeof import('@inertiajs/react')>()),
    usePage: () => ({
        props: {
            auth: { user: null },
            siteTheme: null,
            siteMenu: null,
            brand: { name: 'SoldSolo', houseUrl: 'https://homes.soldsolo.com.au', mainPages: ['sell', 'agents'] },
        },
    }),
    Head: () => null,
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
}));
vi.mock('@/components/soldly/site-footer', () => ({ SiteFooter: () => null }));

const pkg = {
    slug: 'essentials',
    name: 'Essentials',
    summary: 'Everything to sell',
    price_cents: 85000,
    is_addon: false,
    billing_note: '',
    features: ['Listed until sold'],
    highlighted: true,
};
const plan = {
    slug: 'pro',
    name: 'Pro',
    summary: 'Growing agencies',
    monthly_price_cents: 22900,
    yearly_price_cents: 229000,
    features: [],
    highlighted: false,
};

describe('Ways to sell and pricing', () => {
    it('compares the three ways with the private price from admin', () => {
        render(<Sell privateFrom={850} houseUrl="https://homes.soldsolo.com.au" />);
        expect(screen.getByText('A fixed package, from $850')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: "More about with an agent's help" })).toHaveAttribute('href', '/sell/agent-assisted');
    });

    it('lists the tasks an agent can do on the agent-assisted page', () => {
        render(
            <SellWay
                way="assisted"
                packages={[pkg]}
                tasks={[{ key: 'negotiate', label: 'Negotiate offers', help: 'An agent negotiates for you.' }]}
                houseUrl="https://homes.soldsolo.com.au"
            />,
        );
        expect(screen.getByText('Negotiate offers')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Start with Essentials' })).toHaveAttribute('href', 'https://homes.soldsolo.com.au/estimate');
    });

    it('shows packages and plans with their prices', () => {
        render(
            <Pricing
                plans={[plan]}
                comparison={[
                    { area: 'For agents', title: 'AI copilot', ai: true, plans: { [plan.slug]: true } },
                    { area: 'For agents', title: 'Paid ads', ai: false, plans: { [plan.slug]: false } },
                ]}
            />,
        );
        expect(screen.getByRole('heading', { name: 'Pro' })).toBeInTheDocument();
        expect(screen.getByRole('heading', { name: 'Work out your price' })).toBeInTheDocument();
        expect(screen.getByText('AI copilot').closest('tr')).toContainElement(screen.getByLabelText('Included'));
        expect(screen.getByText('Paid ads').closest('tr')).toContainElement(screen.getByLabelText('Not included'));
        expect(screen.getAllByText('socialrealestate.ai')[0].tagName).toBe('STRONG');
        expect(screen.getAllByRole('link', { name: 'Sell it yourself' })[0]).toHaveAttribute('href', '/pricing/sell-it-yourself');
    });

    it('shows the private-seller packages on Sell it yourself', () => {
        render(<SellItYourself packages={[pkg]} houseUrl="https://homes.soldsolo.com.au" />);
        expect(screen.getByRole('heading', { name: 'Sell it yourself', level: 1 })).toBeInTheDocument();
        expect(screen.getByText('Most popular')).toBeInTheDocument();
        expect(screen.getByText('Essentials')).toBeInTheDocument();
    });

    it('sends each person to the right sign-up', () => {
        render(<Start houseUrl="https://homes.soldsolo.com.au" />);
        expect(screen.getByRole('link', { name: /Join as an agency/ })).toHaveAttribute('href', '/agencies/join');
        expect(screen.getByRole('link', { name: /Buy or rent a home/ })).toHaveAttribute('href', 'https://homes.soldsolo.com.au/register');
    });
});
