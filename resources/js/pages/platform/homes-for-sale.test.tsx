import { fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';

const { router } = vi.hoisted(() => ({ router: { get: vi.fn() } }));

vi.mock('@/layouts/platform-layout', () => ({ default: ({ children }: { children: ReactNode }) => <div>{children}</div> }));
vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...rest }: { href: string; children: ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    router,
    usePage: () => ({ props: { brand: { name: 'Soldly' } } }),
}));

import HomesForSale from './homes-for-sale';

const home = {
    id: 'l1',
    url: 'https://homes.example/property/bayview-qld-4564-l1',
    address: '21 Jacaranda Avenue, Bayview QLD 4564',
    suburb: 'Bayview',
    price: 'Offers over $1,280,000',
    status: 'active',
    status_label: 'For sale',
    type: 'House',
    beds: 4,
    baths: 2,
    cars: 2,
    land: '690 m²',
    photo: '/listing-photos/l1/1/medium.jpg',
    photo_altered: false,
    photos: 5,
    is_new: true,
    next_open: 'Open Sat 2 Jan, 9:00am to 9:30am',
    private_times: false,
};
const props = {
    homes: [home],
    total: 1,
    page: 1,
    last_page: 1,
    next: null,
    filters: { suburb: '', property_type: '', min: null, max: null, beds: null, baths: null, show: '', sort: 'newest' },
    show: [{ value: 'open', label: 'Open this week' }],
    sorts: [{ value: 'newest', label: 'Newest first' }],
    houseUrl: 'https://homes.example',
};

describe('Homes for sale (Sprint 70.8)', () => {
    it('lists private homes, each opening its own listing page', () => {
        render(<HomesForSale {...props} />);
        expect(screen.getByRole('heading', { level: 1, name: 'Homes for sale by their owners' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /21 Jacaranda Avenue/ })).toHaveAttribute('href', home.url);
        expect(screen.getByText('Open Sat 2 Jan, 9:00am to 9:30am')).toBeInTheDocument();
        expect(screen.getByText('New this week')).toBeInTheDocument();
    });

    it('searches by suburb and bedrooms, and the quick filters search straight away', () => {
        render(<HomesForSale {...props} />);
        fireEvent.change(screen.getByLabelText('Suburb or postcode'), { target: { value: 'Bayview' } });
        fireEvent.change(screen.getByLabelText('Bedrooms'), { target: { value: '3' } });
        fireEvent.click(screen.getByRole('button', { name: 'Search' }));
        expect(router.get).toHaveBeenLastCalledWith('/homes-for-sale', { suburb: 'Bayview', beds: 3 }, expect.anything());
        fireEvent.click(screen.getByRole('button', { name: 'Open this week' }));
        expect(router.get).toHaveBeenLastCalledWith('/homes-for-sale', expect.objectContaining({ show: 'open' }), expect.anything());
    });

    it('says what to do when nothing matches', () => {
        render(<HomesForSale {...props} homes={[]} total={0} />);
        expect(screen.getByText('No homes match your search yet')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'See all homes for sale' })).toHaveAttribute('href', '/homes-for-sale');
    });
});
