import { fireEvent, render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const { router } = vi.hoisted(() => ({ router: { post: vi.fn(), put: vi.fn(), delete: vi.fn(), patch: vi.fn() } }));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...props }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    router,
    usePage: () => ({
        url: '/agency/billing',
        props: {
            auth: { user: { name: 'Pat', email: 'pat@example.com' } },
            currentAgency: { id: 1, name: 'Harbour Realty', role: 'principal' },
            areas: [],
            errors: {},
            flash: { status: null },
        },
    }),
    useForm: (initial: Record<string, unknown>) => ({
        data: initial,
        setData: vi.fn(),
        post: vi.fn(),
        put: vi.fn(),
        processing: false,
        errors: {},
        reset: vi.fn(),
    }),
}));

import Approvals from './approvals';
import Billing from './billing';
import Packages from './packages';
import PromoCodes from './promo-codes';
import Team from './team';
import WebsiteRequests from './website-requests';

const plans = [
    { slug: 'starter', name: 'Starter', summary: '', monthly_price_cents: 14900, yearly_price_cents: 149000, max_offices: 1, max_members: 5 },
    { slug: 'pro', name: 'Pro', summary: '', monthly_price_cents: 22900, yearly_price_cents: 229000, max_offices: 3, max_members: 20 },
];

const trial = {
    plan: 'pro',
    plan_name: 'Pro',
    interval: 'month' as const,
    price_cents: 22900,
    status: 'trialing',
    status_label: 'Free trial',
    trial_ends_at: '2026-12-22T00:00:00+11:00',
    trial_days_left: 14,
    current_period_ends_at: null,
    cancel_at_period_end: false,
    grace_ends_at: null,
    has_card: false,
};

describe('Agency billing', () => {
    it('shows a tiered price part by part, the price with your agents, and the SRE feed switch (Sprint 30.1)', () => {
        const tiered = [
            plans[0],
            {
                ...plans[1],
                pricing_model: 'per_agency' as const,
                included_agents: 2,
                monthly_price_cents: 19900,
                extra_agent_monthly_cents: 2900,
                sre_feed_monthly_cents: 5000,
            },
            {
                slug: 'agent',
                name: 'Solo',
                summary: '',
                monthly_price_cents: 4900,
                yearly_price_cents: 49000,
                max_offices: 1,
                max_members: 5,
                pricing_model: 'per_agent' as const,
            },
        ];
        render(
            <Billing
                subscription={{
                    ...trial,
                    price_cents: 22800,
                    quote: {
                        agents: 3,
                        subtotal_cents: 22800,
                        gst_cents: 0,
                        total_cents: 22800,
                        lines: [
                            { component: 'base', label: 'Pro website, 2 agents included', quantity: 1, unit_cents: 19900, total_cents: 19900 },
                            { component: 'extra_agent', label: 'Extra agents', quantity: 1, unit_cents: 2900, total_cents: 2900 },
                        ],
                    },
                }}
                plans={tiered}
                agents={3}
                sre_feed={false}
                usage={{ members: 4, offices: 1 }}
                invoices={[]}
                returned={null}
            />,
        );

        expect(screen.getByRole('list', { name: 'What your price is made of' })).toHaveTextContent('Extra agents');
        expect(screen.getByText(/3 agents with a website switched on/)).toBeInTheDocument();
        expect(screen.getByText('$147')).toBeInTheDocument(); // Solo: 3 agents × $49
        expect(screen.getByText(/It adds \$50 a month/)).toBeInTheDocument();
        screen.getByRole('button', { name: 'Turn the feed on' }).click();
        expect(router.put).toHaveBeenCalledWith('/agency/billing/sre-feed', { sre_feed: true }, expect.anything());
    });

    it('asks for a card during a card-free trial and offers the other plans', () => {
        render(<Billing subscription={trial} plans={plans} usage={{ members: 2, offices: 1 }} invoices={[]} returned={null} />);

        expect(screen.getByText('Free trial')).toBeInTheDocument();
        expect(screen.getByText(/14 days left/)).toBeInTheDocument();
        screen.getByRole('button', { name: 'Add a card' }).click();
        expect(router.post).toHaveBeenCalledWith('/agency/billing/checkout', {}, expect.anything());
        expect(screen.getByText('Current plan')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Switch to Starter' })).toBeInTheDocument();
        expect(screen.getByText('No invoices yet')).toBeInTheDocument();
    });

    it('shows card management, overdue payments and invoice downloads', () => {
        render(
            <Billing
                subscription={{
                    ...trial,
                    status: 'past_due',
                    status_label: 'Payment overdue',
                    has_card: true,
                    grace_ends_at: '2027-01-05T00:00:00+11:00',
                }}
                plans={plans}
                usage={{ members: 2, offices: 1 }}
                invoices={[{ id: 'inv1', number: 'SOL-000001', title: 'Tax invoice', total_cents: 22950, issued_at: '2026-12-22T00:00:00+11:00' }]}
                returned={null}
            />,
        );

        expect(screen.getByRole('button', { name: 'Manage card' })).toBeInTheDocument();
        expect(screen.getByText(/Payment overdue\. Please update your card/)).toBeInTheDocument();
        expect(screen.getByText('$229.50')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Download PDF for SOL-000001 (opens in a new tab)' })).toHaveAttribute('href', '/invoices/inv1/pdf');
    });
});

describe('Agency team', () => {
    it('explains the plan limit instead of the invite form when the team is full', () => {
        render(
            <Team
                members={[{ id: 1, name: 'Pat', email: 'pat@example.com', role: 'principal', role_label: 'Principal' }]}
                invitations={[{ id: 9, email: 'sam@example.com', role_label: 'Agent', expires_at: '2026-12-15T00:00:00+11:00' }]}
                roles={[{ value: 'agent', label: 'Agent' }]}
                limit={2}
                used={2}
                canManage
            />,
        );

        expect(screen.getByText('People', { selector: 'dt' }).nextSibling).toHaveTextContent('2 of 2');
        expect(screen.getByText('Places left on your plan').nextSibling).toHaveTextContent('0');
        expect(screen.getByRole('link', { name: 'Lead routing' })).toHaveAttribute('href', '/agency/team/routing');
        screen.getByRole('button', { name: 'Cancel invitation for sam@example.com' }).click();
        expect(router.delete).toHaveBeenCalledWith('/agency/team/invitations/9', expect.anything());
        // Sprint 61.1 (QA v13): the form opens in a dialog.
        fireEvent.click(screen.getByRole('button', { name: '+ Invite people' }));
        const dialog = screen.getByRole('dialog', { name: 'Invite someone' });
        expect(within(dialog).getByRole('link', { name: 'Change plan' })).toHaveAttribute('href', '/agency/billing');
        expect(within(dialog).queryByRole('button', { name: 'Send invitation' })).not.toBeInTheDocument();
    });
});

describe('Agency team invitations (Sprint 61.1)', () => {
    it('invites in a dialog with Cancel and Send invitation', () => {
        render(<Team members={[]} invitations={[]} roles={[{ value: 'agent', label: 'Agent' }]} limit={null} used={1} canManage />);
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: '+ Invite people' }));
        const dialog = screen.getByRole('dialog', { name: 'Invite someone' });
        expect(within(dialog).getByLabelText('Email')).toBeInTheDocument();
        expect(within(dialog).getByRole('button', { name: 'Send invitation' })).toBeInTheDocument();
        fireEvent.click(within(dialog).getByRole('button', { name: 'Cancel' }));
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    });
});

describe('Agency packages', () => {
    it('switches private selling and shows where packages publish, with no HQ minimum (Sprint 30.2, 15C.1)', () => {
        render(
            <Packages
                packages={[
                    {
                        id: 1,
                        slug: 'basic',
                        name: 'Basic',
                        summary: 'Portals',
                        price_cents: 59900,
                        is_addon: false,
                        billing_note: 'Until sold',
                        features: ['A'],
                        highlighted: false,
                        active: true,
                        sort_order: 10,
                        channels: ['website', 'rea'],
                    },
                ]}
                missingTemplates={0}
                signupUrl="https://harbour.example/register"
                storefrontUrl="https://harbour.example"
                privateSelling={false}
            />,
        );

        expect(screen.getByText(/Off: your website shows no packages/)).toBeInTheDocument();
        expect(screen.getByText('Published on: Our website, realestate.com.au')).toBeInTheDocument();
        expect(screen.queryByText(/minimum/)).not.toBeInTheDocument();
        screen.getByRole('button', { name: 'Turn private selling on' }).click();
        expect(router.put).toHaveBeenCalledWith('/agency/packages/private-selling', { private_selling_enabled: true }, expect.anything());
    });

    it('groups packages and add-ons and offers the sign-up link with a QR code', () => {
        render(
            <Packages
                packages={[
                    {
                        id: 1,
                        slug: 'plus',
                        name: 'Plus',
                        summary: 'Most sellers',
                        price_cents: 129500,
                        is_addon: false,
                        billing_note: 'Until sold',
                        features: ['A'],
                        highlighted: true,
                        active: true,
                        sort_order: 30,
                    },
                    {
                        id: 2,
                        slug: 'floor-plan',
                        name: 'Floor plan',
                        summary: 'Measured',
                        price_cents: 14900,
                        is_addon: true,
                        billing_note: 'One-off',
                        features: ['B'],
                        highlighted: false,
                        active: false,
                        sort_order: 120,
                    },
                ]}
                missingTemplates={5}
                signupUrl="https://harbour.stores.soldsolo.com.au/register"
                storefrontUrl="https://harbour.stores.soldsolo.com.au"
            />,
        );

        expect(screen.getByRole('region', { name: 'Packages' })).toHaveTextContent('Plus · $1,295.00');
        expect(screen.getByRole('region', { name: 'Add-ons' })).toHaveTextContent('Floor plan · $149.00');
        expect(screen.getByText('Hidden')).toBeInTheDocument();
        expect(screen.getByText(/5 of SoldSolo's packages and add-ons are not on your storefront/)).toBeInTheDocument();
        expect(screen.getByRole('textbox', { name: 'Link to share' })).toHaveValue('https://harbour.stores.soldsolo.com.au/register');
        expect(screen.getByRole('img', { name: 'QR code for your seller sign-up page' })).toBeInTheDocument();
        screen.getByRole('button', { name: 'Add them' }).click();
        expect(router.post).toHaveBeenCalledWith('/agency/packages/templates', {}, expect.anything());
    });
});

describe('Promo codes', () => {
    it('lists codes with their limits and lets them be switched off', () => {
        render(
            <PromoCodes
                codes={[
                    {
                        id: 4,
                        code: 'SPRING25',
                        description: null,
                        label: '25% off',
                        package_slugs: ['plus'],
                        max_uses: 10,
                        uses: 3,
                        expires_at: null,
                        active: true,
                        usable: true,
                    },
                ]}
                packages={[{ slug: 'plus', name: 'Plus' }]}
                area="agency"
                base="/agency/promo-codes"
            />,
        );

        expect(screen.getByText(/Plus · used 3 of 10 times/)).toBeInTheDocument();
        expect(screen.getByText('Live')).toBeInTheDocument();
        screen.getByRole('button', { name: 'Turn off SPRING25' }).click();
        expect(router.patch).toHaveBeenCalledWith('/agency/promo-codes/4', { active: false }, expect.anything());
    });
});

describe('Approvals', () => {
    it('shows each listing with its automatic checks and the approve and send back actions', () => {
        render(
            <Approvals
                area="agency"
                base="/agency/approvals"
                pending={[
                    {
                        id: 3,
                        submitted_at: '2026-12-11T15:00:00+11:00',
                        due_at: '2026-12-14T15:00:00+11:00',
                        overdue: true,
                        checks: [
                            { key: 'details', label: 'Required details', passed: true, detail: null },
                            { key: 'photos', label: 'Photos', passed: false, detail: '2 photos; at least 5 recommended' },
                        ],
                        listing: {
                            id: 'l1',
                            address: '12 Harbour St, Manly NSW 2095',
                            property_type: 'house',
                            bedrooms: 3,
                            bathrooms: 2,
                            headline: 'Family home',
                            description: 'Lovely',
                            price_display: 'Offers over $1.2m',
                            photos: 2,
                            package: 'Plus',
                            seller: 'Kate',
                            seller_email: 'kate@example.com',
                        },
                    },
                ]}
                recent={[]}
                agents={[{ id: 7, name: 'Sam Agent' }]}
                portals={[{ key: 'rea', name: 'realestate.com.au' }]}
            />,
        );

        expect(screen.getByText('1 waiting, 1 overdue. Sellers and agents are told to expect a reply within one business day.')).toBeInTheDocument();
        expect(screen.getByText('Overdue')).toBeInTheDocument();
        expect(screen.getByText('Automatic checks (1 to look at)')).toBeInTheDocument();
        expect(screen.getByText('2 photos; at least 5 recommended')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Review and approve 12 Harbour St, Manly NSW 2095' })).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Send 12 Harbour St, Manly NSW 2095 back to the seller' })).toBeInTheDocument();
    });

    it('shows SMS and WhatsApp used against the plan allowance', () => {
        render(
            <Billing
                subscription={trial}
                plans={plans}
                usage={{ members: 2, offices: 1 }}
                invoices={[]}
                messages={{ period: '2026-12', allowance: 500, used: 620, sms: 600, whatsapp: 20, over: 120, prices: { sms: 8, whatsapp: 10 } }}
                returned={null}
            />,
        );
        expect(screen.getByText(/620 of 500 messages included/)).toBeInTheDocument();
        expect(screen.getByText(/120 beyond your allowance will be added to your next invoice/)).toBeInTheDocument();
        expect(screen.getByRole('progressbar', { name: 'Messages used' })).toHaveAttribute('aria-valuenow', '620');
    });

    it('shows a quote to approve and pay, and add-ons to buy (Sprint 30.4)', () => {
        render(
            <WebsiteRequests
                requests={[
                    {
                        id: 'r1',
                        title: 'Add a careers page',
                        details: 'Roles and a form',
                        page: '/careers',
                        urgent: false,
                        status: 'quoted',
                        status_label: 'Quoted: waiting for your approval',
                        quote_cents: 45000,
                        quote_days: 5,
                        quote_note: 'Includes the form.',
                        screenshot: null,
                        created_at: '2026-12-13T10:00:00+10:00',
                    },
                ]}
                addons={[{ id: 3, name: 'Careers page', summary: 'Open roles', price_cents: 29900, owned: false }]}
                returned={null}
            />,
        );
        expect(screen.getByText('Quote: $450.00, about 5 working days after you pay')).toBeInTheDocument();
        screen.getByRole('button', { name: 'Approve and pay $450.00' }).click();
        expect(router.post).toHaveBeenCalledWith('/agency/website/requests/r1/pay', {}, expect.anything());
        screen.getByRole('button', { name: 'Buy Careers page' }).click();
        expect(router.post).toHaveBeenCalledWith('/agency/website/addons/3/buy', {}, expect.anything());
        expect(screen.getByRole('button', { name: 'Ask for a quote' })).toBeInTheDocument();
    });
});
