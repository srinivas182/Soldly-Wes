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
    it('sends owners to local agencies, with the directory only once it opens (Sprint 52.1)', () => {
        const { unmount } = render(<Sell directoryOpen={false} />);
        expect(screen.getByRole('heading', { level: 1, name: 'Selling your home? Sell with a local agency.' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Ask for a free appraisal' })).toHaveAttribute('href', '/appraisal');
        expect(screen.queryByRole('link', { name: /Find a .* agency/ })).not.toBeInTheDocument();
        unmount();
        render(<Sell directoryOpen />);
        expect(screen.getByRole('link', { name: /Find a .* agency/ })).toHaveAttribute('href', '/agents');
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
        expect(screen.getByRole('link', { name: 'Find a local agent' })).toHaveAttribute('href', '/sell');
    });

    it('has a tab for agencies, solo agents and private sellers (Sprint 69.3)', () => {
        const soloPlan = {
            slug: 'solo-pro',
            name: 'Solo Pro',
            summary: 'More marketing.',
            monthly_price_cents: 11900,
            yearly_price_cents: 119000,
            features: ['Follow-up plans'],
            highlighted: true,
            ai_credits: 300,
        };
        render(<Pricing plans={[plan]} comparison={[]} audience="agents" soloPlans={[soloPlan]} sellersOpen />);
        expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent('Plans for agents who work in their own name.');
        expect(screen.getByText('Solo agents', { selector: '[aria-current="page"]' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Start my free trial on Solo Pro/ })).toHaveAttribute('href', '/solo-agents/join?plan=solo-pro');
        expect(screen.getByText(/licence that lets you trade in your own name/)).toBeInTheDocument();
        expect(screen.queryByText('Find a local agent')).not.toBeInTheDocument();
    });

    it('shows the private-seller packages on Sell it yourself', () => {
        render(<SellItYourself packages={[pkg]} houseUrl="https://homes.soldsolo.com.au" />);
        expect(screen.getByRole('heading', { name: 'Sell it yourself', level: 1 })).toBeInTheDocument();
        expect(screen.getByText('Most popular')).toBeInTheDocument();
        expect(screen.getByText('Essentials')).toBeInTheDocument();
    });

    it('sends each person to the right sign-up', () => {
        render(<Start houseUrl="https://homes.soldsolo.com.au" />);
        expect(screen.getByRole('link', { name: /An agency/ })).toHaveAttribute('href', '/agencies/join');
        expect(screen.getByRole('link', { name: /A solo agent/ })).toHaveAttribute('href', '/solo-agents/join'); // Sprint 70.6
        expect(screen.getByRole('link', { name: /Buying a home/ })).toHaveAttribute('href', 'https://homes.soldsolo.com.au/register?for=buyer');
    });
});
