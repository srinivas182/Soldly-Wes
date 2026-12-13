import { fireEvent, render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import Search from './search';

const get = vi.fn();
vi.mock('@inertiajs/react', async (orig) => ({
    ...(await orig<typeof import('@inertiajs/react')>()),
    router: { get: (...args: unknown[]) => get(...args) },
    usePage: () => ({ props: { auth: { user: null }, siteTheme: null, siteMenu: null, name: 'SoldSolo' } }),
    Head: () => null,
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
}));
vi.mock('@/components/soldly/site-footer', () => ({ SiteFooter: () => null }));

const card = {
    id: 'a1',
    url: 'https://harbour.soldsolo.com.au/property/manly-nsw-2095-a1?from=main',
    address: '12 Harbour St, Manly',
    suburb: 'Manly',
    headline: 'Sunny home',
    price: '$1,500,000',
    status: 'active',
    status_label: 'For sale',
    type: 'House',
    beds: 3,
    baths: 2,
    cars: 1,
    land: null,
    photo: null,
    photo_altered: false,
    listed_by: 'Harbour Realty',
};

const props = {
    mode: 'buy' as const,
    title: 'Homes for sale',
    filters: {},
    results: { data: [card], total: 1, current: 1, last: 1, prev: null, next: null },
    propertyTypes: { house: 'House', unit: 'Unit' },
    alertsUrl: 'https://homes.soldsolo.com.au/buyer-alerts',
};

describe('Main site search', () => {
    it('shows who listed each home and links to its own page', () => {
        render(<Search {...props} />);
        expect(screen.getByText('Listed by Harbour Realty')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /12 Harbour St/ })).toHaveAttribute('href', card.url);
        expect(within(screen.getByRole('navigation', { name: 'Listing type' })).getByRole('link', { name: 'Buy' })).toHaveAttribute(
            'aria-current',
            'page',
        );
    });

    it('searches with the seller filter and leaves empty values out', () => {
        render(<Search {...props} />);
        fireEvent.change(screen.getByLabelText('Suburb or postcode'), { target: { value: 'Manly' } });
        fireEvent.change(screen.getByLabelText('Sold by'), { target: { value: 'private' } });
        fireEvent.click(screen.getByRole('button', { name: 'Search' }));
        expect(get).toHaveBeenCalledWith('/buy', { suburb: 'Manly', seller: 'private' }, { preserveScroll: true });
    });

    it('saves the search as a home alert with the filters filled in', () => {
        render(<Search {...props} filters={{ suburb: 'Manly', beds: 3 }} />);
        expect(screen.getByRole('link', { name: 'Save this search and get alerts' })).toHaveAttribute(
            'href',
            'https://homes.soldsolo.com.au/buyer-alerts?suburb_name=Manly&beds=3',
        );
    });

    it('has no seller filter on Rent', () => {
        render(<Search {...props} mode="rent" title="Homes for rent" alertsUrl={null} />);
        expect(screen.queryByLabelText('Sold by')).not.toBeInTheDocument();
        expect(screen.getByLabelText('Min rent')).toBeInTheDocument();
    });
});
