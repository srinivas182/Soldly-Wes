import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const { router } = vi.hoisted(() => ({ router: { post: vi.fn(), put: vi.fn(), delete: vi.fn() } }));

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

import Billing from './billing';
import Team from './team';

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
        expect(screen.getByRole('link', { name: 'Download PDF for SOL-000001' })).toHaveAttribute('href', '/invoices/inv1/pdf');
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

        expect(screen.getByText('2 of 2 places on your plan used')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Change plan' })).toHaveAttribute('href', '/agency/billing');
        expect(screen.queryByRole('button', { name: 'Send invitation' })).not.toBeInTheDocument();
        screen.getByRole('button', { name: 'Cancel invitation for sam@example.com' }).click();
        expect(router.delete).toHaveBeenCalledWith('/agency/team/invitations/9', expect.anything());
    });
});
