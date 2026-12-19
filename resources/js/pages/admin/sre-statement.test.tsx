import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn(), post: vi.fn(), put: vi.fn() },
    usePage: () => ({ props: { flash: { status: null }, errors: {}, auth: { isSuperAdmin: true } } }),
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
    useForm: () => ({ data: { file: null }, setData: vi.fn(), post: vi.fn(), processing: false, errors: {} }),
}));

import SreStatementPage from './sre-statement';

describe('SRE statement (Sprint 32.1)', () => {
    it('blocks closing until differences are explained', () => {
        render(
            <SreStatementPage
                months={[{ period: '2027-03', closed: false }]}
                statement={{
                    period: '2027-03',
                    status: 'open',
                    closed_at: null,
                    lines: [{ reference: 'ord1', date: '2027-03-02', listing: '10 Bay Street', description: 'SRE', cents: 19900 }],
                    reconciliation: [{ reference: 'ord1', soldly_cents: 19900, sre_cents: 15000, result: 'differs', note: null }],
                    agency_orders: [],
                    totals: { lines: 1, owed_cents: 19900, referral_cents: 0, net_cents: 19900, sre_figures: true, unexplained: 1 },
                    referral_percent: 0,
                }}
            />,
        );
        expect(screen.getAllByText('$199.00').length).toBeGreaterThan(0);
        expect(screen.getByText('Amounts differ')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Close the month and send to SRE' })).toBeDisabled();
        expect(screen.getByLabelText('Note for ord1')).toBeInTheDocument();
    });
});
