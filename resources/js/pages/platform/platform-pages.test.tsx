import { fireEvent, render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const page = { props: { auth: { user: null }, flash: { status: null as string | null }, turnstileSiteKey: null } };

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...props }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    usePage: () => page,
    useForm: (initial: Record<string, unknown>) => ({
        data: initial,
        setData: vi.fn(),
        post: vi.fn(),
        processing: false,
        errors: {},
        reset: vi.fn(),
    }),
}));

import { mainNav } from '@/layouts/platform-layout';
import CollectionNotice from '../legal/collection-notice';
import Demo from './demo';

import PlatformHome, { type AgencyPlan } from './home';

const plan = (slug: string, name: string, cents: number, extra: Partial<AgencyPlan> = {}): AgencyPlan => ({
    slug,
    name,
    summary: `${name} summary`,
    monthly_price_cents: cents,
    yearly_price_cents: cents * 10,
    trial_days: 14,
    max_offices: 1,
    max_members: 5,
    features: [`${name} feature`],
    highlighted: false,
    ...extra,
});

const faqs = [
    { question: 'Do sellers pay SoldSolo or my agency?', answer: 'Your agency. Sellers pay by card straight into your own Stripe account.' },
];

describe('SoldSolo for agencies home page (Sprint 52.2)', () => {
    const plans = [
        plan('starter', 'Starter', 14900),
        plan('pro', 'Pro', 22900, { highlighted: true, max_offices: 3 }),
        plan('network', 'Network', 39900, { max_offices: null, max_members: null }),
    ];

    it('opens with the platform for agencies, six slides chosen with tabs, and a pause button', () => {
        render(<PlatformHome plans={plans} faqs={faqs} />);

        expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent('Build your own agency. Say yes to every seller.');
        expect(screen.getByText('The modern agency model')).toBeInTheDocument();
        const tabs = screen.getAllByRole('tab');
        expect(tabs).toHaveLength(6);
        expect(tabs[0]).toHaveAttribute('aria-selected', 'true');
        fireEvent.click(screen.getByRole('tab', { name: /New income/ }));
        expect(screen.getByRole('tab', { name: /New income/ })).toHaveAttribute('aria-selected', 'true');
        expect(screen.getByText('Say yes to every seller. Earn at every level.')).toBeVisible();
        fireEvent.keyDown(screen.getByRole('tablist'), { key: 'ArrowRight' });
        expect(screen.getByRole('tab', { name: /Portals/ })).toHaveAttribute('aria-selected', 'true');
        expect(screen.getByRole('button', { name: 'Pause the slides' })).toBeInTheDocument();
        expect(screen.getAllByRole('link', { name: 'Start free trial' })[0]).toHaveAttribute('href', '/agencies/join');
    });

    it('links every module to its part of Why SoldSolo by name', () => {
        render(<PlatformHome plans={plans} faqs={faqs} />);
        expect(screen.getByRole('link', { name: 'See sales packages' })).toHaveAttribute('href', '/features#packages');
        expect(screen.getByRole('link', { name: 'See how switching works' })).toHaveAttribute('href', '/features#move');
        expect(screen.getByRole('link', { name: 'See Ask SoldSolo' })).toHaveAttribute('href', '/features#ai');
        expect(screen.getByRole('heading', { name: 'Switch in a day, with a plan to keep your listings live.' })).toBeInTheDocument();
        expect(screen.queryByText(/Nothing is lost|never see a gap/)).not.toBeInTheDocument();
    });

    it('works out the income with the real plan price', () => {
        render(<PlatformHome plans={plans} faqs={faqs} />);
        const form = screen.getByRole('form', { name: 'What could those lost listings be worth?' });
        expect(within(form).getByText('$2,990')).toBeInTheDocument();
        expect(within(form).getByText('−$149')).toBeInTheDocument();
        expect(within(form).getByText('$2,841')).toBeInTheDocument();
        expect(within(form).getByText('That’s $34,092 a year.')).toBeInTheDocument();
        expect(within(form).getByText('Income if those sellers go elsewhere')).toBeInTheDocument();
        expect(within(form).getByText(/Example only, not a guarantee of income/)).toBeInTheDocument();
        fireEvent.change(within(form).getByLabelText('Extra sellers you could win each month'), { target: { value: '10' } });
        expect(within(form).getByText('$14,801')).toBeInTheDocument();
    });

    it('shows every plan with its price and a trial link', () => {
        render(<PlatformHome plans={plans} faqs={faqs} />);
        const pricing = screen.getByRole('heading', { name: 'Simple pricing that grows with your agency.' }).closest('section')!;

        expect(within(pricing).getByText('$149')).toBeInTheDocument();
        expect(within(pricing).getByText('Recommended')).toBeInTheDocument();
        expect(within(pricing).getByText('Pay yearly and get 12 months for the price of 10.')).toBeInTheDocument();
        expect(within(pricing).getByText(/Portal fees may apply/)).toBeInTheDocument();
        expect(within(pricing).getByText('or $3,990 a year')).toBeInTheDocument();
        expect(within(pricing).getByRole('link', { name: 'Start my free trial of Pro' })).toHaveAttribute('href', '/agencies/join?plan=pro');
    });

    it('shows an agency fee plus a price per agent as one total with the first agent included (owner, 28 Dec 2026)', () => {
        render(
            <PlatformHome
                plans={[
                    plan('starter', 'Starter', 5000, {
                        pricing_model: 'per_agency',
                        included_agents: 0,
                        extra_agent_monthly_cents: 9900,
                        extra_agent_yearly_cents: 99000,
                    }),
                ]}
                faqs={[]}
            />,
        );
        const pricing = screen.getByRole('heading', { name: 'Simple pricing that grows with your agency.' }).closest('section')!;
        expect(within(pricing).getByText('$149')).toBeInTheDocument();
        expect(within(pricing).getByText('Includes your first agent')).toBeInTheDocument();
        expect(within(pricing).getByText('Extra agents $99 each a month')).toBeInTheDocument();
        expect(within(pricing).getByText(/Yearly: \$1,490, plus \$990 per extra agent/)).toBeInTheDocument();
    });

    it('books live demos on HQ’s booking page when set, and shows the founding offer only when it is on', () => {
        const { unmount } = render(<PlatformHome plans={plans} faqs={faqs} />);
        expect(screen.getAllByRole('link', { name: 'Book my free demo' })[0]).toHaveAttribute('href', '/demo');
        expect(screen.queryByRole('heading', { name: /Founding agencies/ })).not.toBeInTheDocument();
        unmount();
        (page.props as Record<string, unknown>).brand = { demoUrl: 'https://calendly.com/soldly/demo' };
        render(<PlatformHome plans={plans} faqs={faqs} founding={{ places: 10, taken: 3, months: 24 }} />);
        const booking = screen.getAllByRole('link', { name: /Book my free demo/ })[0];
        expect(booking).toHaveAttribute('href', 'https://calendly.com/soldly/demo');
        expect(booking).toHaveAttribute('target', '_blank');
        expect(screen.getByRole('heading', { name: 'Founding agencies: 10 places' })).toBeInTheDocument();
        expect(screen.getByRole('img', { name: '3 of 10 places taken, 7 left' })).toBeInTheDocument();
        delete (page.props as Record<string, unknown>).brand;
    });

    it('sells to agencies only: no private-seller packages on the page', () => {
        const { container } = render(<PlatformHome plans={plans} faqs={faqs} />);
        expect(screen.queryByRole('heading', { name: 'Sell it yourself' })).not.toBeInTheDocument();
        expect(container.textContent).not.toMatch(/Start with Free/);
    });

    it('shows the questions agencies ask with their answers visible', () => {
        render(<PlatformHome plans={plans} faqs={faqs} />);

        expect(screen.getByRole('heading', { name: 'Do sellers pay SoldSolo or my agency?' })).toBeInTheDocument();
        expect(screen.getByText(/straight into your own Stripe account/)).toBeInTheDocument();
    });
});

describe('Demo page', () => {
    it('hides the bot trap field from people and links the collection notice', () => {
        render(<Demo intent="trial" plan="pro" />);

        expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent('Start your 14-day free trial');
        expect(screen.getByLabelText('Leave this empty').closest('[aria-hidden="true"]')).not.toBeNull();
        expect(screen.getByLabelText('Leave this empty')).toHaveAttribute('tabindex', '-1');
        expect(screen.getByRole('link', { name: 'collection notice' })).toHaveAttribute('href', '/collection-notice');
        expect(screen.getByRole('button', { name: 'Request my free trial' })).toBeInTheDocument();
    });

    it('marks the required fields with * (Sprint 54.1)', () => {
        render(<Demo intent="demo" plan={null} />);
        expect(screen.getByText(/Fields marked/)).toBeInTheDocument();
        for (const name of [
            /^Your name\s*\* \(required\)$/,
            /^Email\s*\* \(required\)$/,
            /^Phone\s*\* \(required\)$/,
            /^Agency name\s*\* \(required\)$/,
        ]) {
            expect(screen.getByLabelText(name)).toBeInTheDocument();
        }
        expect(screen.getByLabelText('Number of offices (optional)')).toBeInTheDocument();
    });

    it('thanks the person once the request is sent', () => {
        page.props.flash.status = 'enquiry-sent';
        render(<Demo intent="demo" plan={null} />);
        expect(screen.getByRole('status')).toHaveTextContent("Thanks, we've got it.");
        page.props.flash.status = null;
    });
});

describe('Legal pages', () => {
    const legal = { entity_name: 'SoldSolo Pty Ltd', abn: '12 345 678 901', reviewed: false, updated: '9 December 2026' };

    it('show a draft notice until a lawyer has reviewed them', () => {
        const { rerender } = render(<CollectionNotice legal={legal} contact={{ privacy_email: 'privacy@soldly.test' }} />);
        expect(screen.getByRole('note')).toHaveTextContent('Draft for legal review');
        expect(screen.getByText(/ABN 12 345 678 901/)).toBeInTheDocument();

        rerender(<CollectionNotice legal={{ ...legal, reviewed: true }} contact={{ privacy_email: 'privacy@soldly.test' }} />);
        expect(screen.queryByRole('note')).toBeNull();
    });
});

describe('Main menu (Sprint 52.2, 52.4)', () => {
    it('is about the product, with Find a SoldSolo agency only once the directory opens', () => {
        expect(mainNav([], '').map((i) => i.label)).toEqual([
            'Home',
            'How it works',
            'Designs',
            'Why SoldSolo',
            'Switch to SoldSolo',
            'Pricing',
            'Contact us',
        ]);
        expect(mainNav([], '', true)).toContainEqual({ label: 'Find a SoldSolo agency', href: '/agents' });
    });
});
