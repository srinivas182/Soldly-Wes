import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
    router: { post: vi.fn() },
    usePage: () => ({
        url: '/seller/receipts',
        props: { auth: { user: { name: 'Kate', email: 'k@example.com' } }, areas: [], errors: {}, flash: {} },
    }),
}));

import Receipts from './receipts';

describe('Seller receipts (Sprint 58.4)', () => {
    it('totals the payments and points questions to the inbox', () => {
        render(
            <Receipts
                orders={[
                    {
                        id: 'o1',
                        paid_at: '2026-11-15T00:00:00Z',
                        status: 'paid',
                        listing: '7 Elm Court',
                        description: 'Plus package',
                        total_cents: 129500,
                        refunded_cents: 0,
                        documents: [{ id: 'd1', number: 'A1-000001', title: 'Invoice' }],
                    },
                ]}
            />,
        );
        expect(screen.getByText('Paid in all')).toBeInTheDocument();
        expect(screen.getAllByText('$1,295.00').length).toBeGreaterThan(0);
        expect(screen.getByRole('link', { name: 'inbox' })).toHaveAttribute('href', '/seller/inbox');
    });

    it('has no totals before the first payment', () => {
        render(<Receipts orders={[]} />);
        expect(screen.getByText('No payments yet')).toBeInTheDocument();
        expect(screen.queryByText('Paid in all')).toBeNull();
    });
});
