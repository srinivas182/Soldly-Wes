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

describe('Platform overview', () => {
    it('shows MRR, trial conversion, churn and what needs attention', () => {
        render(<AdminDashboard stats={{ agencies: 4, users: 20, new_enquiries: 2, licences_to_check: 1, approvals_waiting: 3 }} billing={metrics} />);

        expect(screen.getByText('$711')).toBeInTheDocument();
        expect(screen.getByText('80%')).toBeInTheDocument();
        expect(screen.getByText('25%')).toBeInTheDocument();
        expect(screen.getByText('$1,424')).toBeInTheDocument(); // collected less refunds
        expect(screen.getByRole('link', { name: 'Listings waiting for approval' })).toHaveAttribute('href', '/admin/approvals');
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
