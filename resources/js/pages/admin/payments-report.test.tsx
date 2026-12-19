import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({ props: { auth: { isSuperAdmin: true } } }),
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
}));

import PaymentsReport from './payments-report';

describe('Payments report (Sprint 48.4)', () => {
    it('shows methods with a total, SRE payments and what needs a look', () => {
        render(
            <PaymentsReport
                months={['2026-12', '2026-11']}
                report={{
                    period: '2026-12',
                    methods: [
                        { method: 'card', label: 'Card', orders: 2, cents: 150000 },
                        { method: 'property_credit', label: 'Property.Credit (at settlement)', orders: 1, cents: 142450 },
                    ],
                    sre: { paid_cents: 19900, paid: 1, refunded_cents: 0, waiting: 1, cancelled: 0 },
                    attention: [{ kind: 'sre', text: 'SRE package FlexSale for 12 Harbour St is waiting to be paid.' }],
                }}
            />,
        );
        expect(screen.getByRole('row', { name: /Card 2/ })).toBeInTheDocument();
        expect(screen.getByRole('row', { name: /Total/ })).toHaveTextContent('$2,924.50');
        expect(screen.getByText('Needs a look (1)')).toBeInTheDocument();
        expect(screen.getByText(/FlexSale for 12 Harbour St/)).toBeInTheDocument();
    });
});
