import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...props }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    router: { get: vi.fn(), post: vi.fn() },
    usePage: () => ({
        url: '/admin/billing',
        props: { auth: { user: { name: 'Admin', email: 'admin@example.com' } }, currentAgency: null, areas: [], errors: {}, flash: { status: null } },
    }),
    useForm: (initial: Record<string, unknown>) => ({ data: initial, setData: vi.fn(), post: vi.fn(), processing: false, errors: {} }),
}));

import AdminBilling from './billing';
import AdminDashboard from './dashboard';

const metrics = {
    mrr_cents: 71050,
    paying: 3,
    trial_mrr_cents: 14900,
    trialing: 1,
    trial_conversion: 0.8,
    trials_ended: 5,
    churn: 0.25,
    churned: 1,
    seller_revenue_cents: 129500,
    subscription_revenue_cents: 22900,
    refunds_cents: 10000,
};

describe('Command centre (Sprint 59.3)', () => {
    it('shows the trends, what is waiting, trials ending, platform health and the funnel', () => {
        render(
            <AdminDashboard
                stats={{ agencies: 4, users: 20, new_enquiries: 2, licences_to_check: 1, approvals_waiting: 3 }}
                billing={metrics}
                name="Wes"
                queue={{
                    total: 2,
                    overdue: 1,
                    groups: { licences: 'Licences' },
                    top: [
                        {
                            key: 'agency-licence-1',
                            group: 'licences',
                            kind: 'licence',
                            title: 'Check the licence for Harbour Homes',
                            detail: 'NSW NSW-12345',
                            since: null,
                            due: new Date(Date.now() - 2 * 86_400_000).toISOString(),
                            state: 'overdue',
                            href: '/admin/agencies?filter=licence',
                            todo: 'Check it.',
                            facts: [],
                            agency_id: 1,
                            action: null,
                            assignee: null,
                        },
                    ],
                }}
                centre={{
                    trend: { months: ['2026-11', '2026-12'], mrr: [60000, 71050], paying: [2, 3] },
                    trials: {
                        ending_7_days: 1,
                        no_card: 1,
                        list: [{ agency_id: 2, name: 'Bay Realty', plan: 'Starter', days_left: 6, has_card: false, people: 2, listings: 4 }],
                    },
                    health: [{ label: 'Email', ok: true, text: 'Sending with Brevo', href: '/admin/integrations' }],
                    funnel: [
                        { label: 'Agency site visits', value: 120 },
                        { label: 'Trials started', value: 6 },
                    ],
                }}
            />,
        );

        expect(screen.getByRole('heading', { name: /, Wes$/ })).toBeInTheDocument();
        expect(screen.getByText(/2 things are waiting for you, 1 overdue/)).toBeInTheDocument();
        expect(screen.getByText('$711')).toBeInTheDocument();
        expect(screen.getByText('+18.4%')).toBeInTheDocument();
        expect(screen.getByRole('img', { name: 'Monthly recurring revenue over the last 12 months' })).toBeInTheDocument();
        expect(screen.getByText('Check the licence for Harbour Homes')).toBeInTheDocument();
        expect(screen.getAllByText('Overdue by 2 days').length).toBeGreaterThan(0);
        expect(screen.getByRole('link', { name: 'Bay Realty' })).toHaveAttribute('href', '/admin/agencies?agency=2');
        expect(screen.getByText('No card · 6 days')).toBeInTheDocument();
        expect(screen.getByText('Sending with Brevo')).toBeInTheDocument();
        expect(screen.getByText('Agency site visits')).toBeInTheDocument();
    });

    it('still works without the command centre data', () => {
        render(<AdminDashboard stats={{ agencies: 4, users: 20, new_enquiries: 2, licences_to_check: 1, approvals_waiting: 3 }} billing={metrics} />);
        expect(screen.getByText('$711')).toBeInTheDocument();
        expect(screen.getByText('Nothing waiting')).toBeInTheDocument();
    });
});

describe('Admin billing', () => {
    it('offers refunds only where SoldSolo took the payment, and flags the policy', () => {
        render(
            <AdminBilling
                view="payments"
                filter={null}
                q=""
                metrics={metrics}
                rows={{
                    total: 2,
                    links: [],
                    data: [
                        {
                            id: 'o1',
                            kind: 'seller_package',
                            status: 'paid',
                            buyer: 'Kate',
                            buyer_email: 'kate@example.com',
                            paid_to: 'SoldSolo',
                            listing: '12 Harbour St',
                            total_cents: 129500,
                            refunded_cents: 0,
                            refundable_cents: 129500,
                            within_policy: false,
                            paid_at: '2026-12-01T10:00:00+11:00',
                        },
                        {
                            id: 'o2',
                            kind: 'seller_package',
                            status: 'paid',
                            buyer: 'Ben',
                            buyer_email: 'ben@example.com',
                            paid_to: 'Harbour Realty',
                            listing: null,
                            total_cents: 99000,
                            refunded_cents: 0,
                            refundable_cents: 0,
                            within_policy: true,
                            paid_at: '2026-12-02T10:00:00+11:00',
                        },
                    ],
                }}
            />,
        );

        expect(screen.getAllByRole('button', { name: /^Refund/ })).toHaveLength(1);
        fireEvent.click(screen.getByRole('button', { name: 'Refund Kate, $1,295.00' }));
        expect(screen.getByLabelText('Amount ($)')).toHaveValue('1295.00');
        expect(screen.getByText('Outside the refund policy: refund anyway')).toBeInTheDocument();
        expect(screen.getByText(/paid to Harbour Realty/)).toBeInTheDocument();
    });
});
