import { render, screen, within } from '@testing-library/react';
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

describe('SoldSolo for agencies home page', () => {
    const plans = [
        plan('starter', 'Starter', 14900),
        plan('pro', 'Pro', 22900, { highlighted: true, max_offices: 3 }),
        plan('network', 'Network', 39900, { max_offices: null, max_members: null }),
    ];

    it('has one main heading aimed at agencies and the main calls to action', () => {
        render(<PlatformHome plans={plans} faqs={faqs} />);

        expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent('Win the sellers');
        expect(screen.getByRole('link', { name: 'Start 14-day free trial' })).toHaveAttribute('href', '/agencies/join');
        expect(screen.getAllByRole('link', { name: 'Book a demo' })[0]).toHaveAttribute('href', '/demo');
    });

    it('shows every plan with its price, limits and a trial link', () => {
        render(<PlatformHome plans={plans} faqs={faqs} />);
        const pricing = screen.getByRole('heading', { name: 'Plans for agencies and agents' }).closest('section')!;

        expect(within(pricing).getByText('$149')).toBeInTheDocument();
        expect(within(pricing).getByText('$229')).toBeInTheDocument();
        expect(within(pricing).getByText('Most popular')).toBeInTheDocument();
        expect(within(pricing).getByText('or $3,990 a year')).toBeInTheDocument();
        expect(within(pricing).getByRole('link', { name: 'Start free trial of Pro' })).toHaveAttribute('href', '/agencies/join?plan=pro');
    });

    it('labels the product preview as an example and names no competitor', () => {
        const { container } = render(<PlatformHome plans={plans} faqs={faqs} />);

        expect(screen.getByText('Example')).toBeInTheDocument();
        expect(container.textContent).not.toMatch(/mantis/i);
        expect(screen.getByRole('table', { name: /typical private-sale software/i })).toBeInTheDocument();
    });

    it('shows the questions agencies ask with their answers visible', () => {
        render(<PlatformHome plans={plans} faqs={faqs} />);

        expect(screen.getByRole('heading', { name: 'Do sellers pay SoldSolo or my agency?' })).toBeInTheDocument();
        expect(screen.getByText(/payments? .*straight into your own Stripe account|straight into your own Stripe account/)).toBeInTheDocument();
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

describe('Home page showcase (Sprint 36.2)', () => {
    const areas = {
        agencies: {
            title: 'For agencies',
            intro: 'Run a private-sale service.',
            groups: [
                {
                    name: 'Service',
                    items: [
                        { title: 'Your own branded site', body: 'Your sub-domain.', sprint: '4', top: true },
                        { title: 'Rentals', body: 'Lease homes.', sprint: '30' },
                    ],
                },
            ],
        },
    };

    it('shows why, the highlights of each audience with a link to the rest, and recently added', () => {
        render(
            <PlatformHome
                plans={[]}
                faqs={[]}
                areas={areas}
                featureCount={2}
                recent={[{ id: 1, title: 'Services and fees', body: 'Sellers confirm their mobile.', date: '2027-03-16' }]}
                trialDays={21}
            />,
        );
        expect(screen.getByRole('heading', { name: 'Why SoldSolo' })).toBeInTheDocument();
        expect(screen.getByText('Your own branded site.')).toBeInTheDocument();
        expect(screen.queryByText('Rentals.')).not.toBeInTheDocument();
        expect(screen.getByRole('link', { name: /See all 2\s*for agencies/ })).toHaveAttribute('href', '/features#agencies');
        expect(screen.getByRole('link', { name: 'See all 2 features' })).toHaveAttribute('href', '/features');
        expect(screen.getByRole('heading', { name: 'Recently added' })).toBeInTheDocument();
        expect(screen.getByText('Start 21-day free trial')).toBeInTheDocument();
    });
});
