import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { get: vi.fn(), post: vi.fn() },
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return { data, errors: {}, processing: false, setData: (k: keyof T, v: unknown) => setState((d) => ({ ...d, [k]: v })), post: vi.fn() };
        },
        usePage: () => ({
            url: '/admin/partner-statements',
            props: { auth: { user: { name: 'HQ' }, isSuperAdmin: true }, currentAgency: null, areas: [], brand: { name: 'SoldSolo' }, flash: {} },
        }),
    };
});

import PartnerStatements, { type PartnerStatementsProps } from './partner-statements';

const settings = {
    partner_a_name: 'MCS',
    partner_a_email: 'mcs@example.com',
    partner_b_name: 'AU partner',
    partner_b_email: '',
    split_a_percent: 50,
};
const statement: NonNullable<PartnerStatementsProps['statement']> = {
    period: '2027-03',
    revenue: [{ kind: 'subscription', label: 'Agency plans', orders: 2, total_cents: 99000, gst_cents: 9000 }],
    gross_cents: 99000,
    application_fees_cents: 2000,
    refunds_cents: 0,
    refunds: 0,
    gst_cents: 9000,
    stripe_fees_cents: 1000,
    net_cents: 91000,
    partners: [
        { name: 'MCS', percent: 50, cents: 45500 },
        { name: 'AU partner', percent: 50, cents: 45500 },
    ],
    reconciliation: {
        stripe_available: true,
        stripe_charges_cents: 100000,
        soldsolo_orders_cents: 99000,
        difference_cents: 1000,
        payouts_cents: 90000,
        payouts: 2,
    },
    generated_at: '2027-04-02T00:00:00Z',
    sent_at: null,
};

describe('Partner revenue statement', () => {
    it('shows the lines, each partner’s share and flags a gap with Stripe', () => {
        render(<PartnerStatements period="2027-03" statement={statement} periods={[]} settings={settings} />);
        expect(screen.getByRole('row', { name: /Amount to share/ })).toHaveTextContent('$910.00');
        expect(screen.getByRole('row', { name: /AU partner \(50%\)/ })).toHaveTextContent('$455.00');
        expect(screen.getByText(/Difference: \$10.00/)).toHaveTextContent('look into this');
        expect(screen.getByRole('link', { name: 'Download CSV' })).toHaveAttribute('href', '/admin/partner-statements/2027-03.csv');
    });

    it('offers to work out a month not done yet', () => {
        render(<PartnerStatements period="2027-03" statement={null} periods={[]} settings={settings} />);
        expect(screen.getByRole('button', { name: 'Work it out' })).toBeInTheDocument();
        expect(screen.queryByRole('link', { name: 'Download CSV' })).not.toBeInTheDocument();
    });
});
