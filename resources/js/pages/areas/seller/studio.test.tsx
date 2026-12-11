import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...props }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    router: { post: vi.fn() },
    usePage: () => ({
        url: '/seller/studio',
        props: { auth: { user: { name: 'Kate Wilson', email: 'kate@example.com' } }, currentAgency: null, areas: [], brand: { name: 'SoldSolo' } },
    }),
}));

import SellerStudio from './studio';

describe('Seller Listing Studio entry (Sprint 21.1)', () => {
    it('links each open listing and marks finished ones', () => {
        render(
            <SellerStudio
                estimateUrl="https://homes.soldsolo.com.au/estimate"
                listings={[
                    { id: 'a1', address: '14 Banksia Crescent', status: 'draft', statusLabel: 'Draft', score: 58, editable: true },
                    { id: 'b2', address: '3 Wattle Street', status: 'sold', statusLabel: 'Sold', score: 90, editable: false },
                ]}
            />,
        );
        expect(screen.getByRole('link', { name: 'Open in Listing Studio' })).toHaveAttribute('href', '/seller/listings/a1/edit');
        expect(screen.getByText('Finished, so it cannot be changed')).toBeInTheDocument();
        expect(screen.queryByText('Get my free estimate')).toBeNull();
    });

    it('shows how to start when nothing is open', () => {
        render(<SellerStudio estimateUrl="https://homes.soldsolo.com.au/estimate" listings={[]} />);
        expect(screen.getByRole('link', { name: 'Get my free estimate' })).toHaveAttribute('href', 'https://homes.soldsolo.com.au/estimate');
    });
});
