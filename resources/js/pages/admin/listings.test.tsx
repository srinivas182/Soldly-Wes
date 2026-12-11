import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const get = vi.fn();
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...props }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    router: { get: (...a: unknown[]) => get(...a), post: vi.fn() },
    usePage: () => ({
        url: '/admin/listings',
        props: {
            auth: { user: { name: 'Admin', email: 'a@example.com' }, isSuperAdmin: true },
            currentAgency: null,
            areas: [],
            brand: { name: 'SoldSolo' },
        },
    }),
}));

import AdminListings from './listings';

const listing = {
    id: '01abc',
    address: '14 Banksia Crescent, Dunsborough WA 6281',
    state: 'WA',
    type: 'sale',
    status: 'active',
    statusLabel: 'Active',
    price: 'Offers over $1.2m',
    owner: 'Private seller: Olivia Chen',
    private: true,
    listed_at: '2026-12-11T10:00:00Z',
    updated_at: null,
    publicUrl: 'https://homes.soldsolo.com.au/property/dunsborough-wa-6281-01abc',
};

describe('Admin listings (Sprint 21.1)', () => {
    it('lists listings with links and filters by status', () => {
        render(
            <AdminListings
                filters={{ q: '', status: 'all', owner: 'all', state: 'all' }}
                counts={{ all: 1, live: 1, private: 1 }}
                listings={{ data: [listing], total: 1, current_page: 1, last_page: 1, prev: null, next: null }}
            />,
        );
        expect(screen.getByText('Private seller: Olivia Chen')).toBeInTheDocument();
        const links = screen.getAllByRole('link');
        expect(links.find((a) => a.textContent?.startsWith('View'))).toHaveAttribute('href', listing.publicUrl);
        expect(links.find((a) => a.textContent?.startsWith('Open in Listing Studio for 14 Banksia'))).toHaveAttribute(
            'href',
            '/admin/listings/01abc/edit',
        );
        fireEvent.change(screen.getByLabelText('Status'), { target: { value: 'live' } });
        expect(get).toHaveBeenCalledWith('/admin/listings', expect.objectContaining({ status: 'live' }), expect.anything());
    });
});
