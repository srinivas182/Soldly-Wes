import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import MainHome from './main-home';

const get = vi.fn();
let mainPages: string[] = [];
vi.mock('@inertiajs/react', async (orig) => ({
    ...(await orig<typeof import('@inertiajs/react')>()),
    router: { get: (...args: unknown[]) => get(...args) },
    usePage: () => ({
        props: {
            auth: { user: null },
            siteTheme: null,
            siteMenu: null,
            brand: { name: 'SoldSolo', houseUrl: 'https://homes.soldsolo.com.au', platformUrl: 'https://soldsolo.com.au', mainPages },
        },
    }),
    Head: () => null,
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
}));
vi.mock('@/components/soldly/site-footer', () => ({ SiteFooter: () => null }));

const props = { latest: [], totalForSale: 12, privateFrom: 695, houseUrl: 'https://homes.soldsolo.com.au' };

describe('Main site home', () => {
    it('searches the chosen tab with the place typed', () => {
        render(<MainHome {...props} />);
        fireEvent.click(screen.getByLabelText('Rent'));
        fireEvent.change(screen.getByLabelText('Suburb or postcode'), { target: { value: ' Manly ' } });
        fireEvent.click(screen.getByRole('button', { name: 'Search' }));
        expect(get).toHaveBeenCalledWith('/rent', { suburb: 'Manly' });
    });

    it('shows the three ways to sell with the private package price', () => {
        render(<MainHome {...props} />);
        expect(screen.getByRole('heading', { name: 'Sell it yourself' })).toBeInTheDocument();
        expect(screen.getByRole('heading', { name: "With an agent's help" })).toBeInTheDocument();
        expect(screen.getByRole('heading', { name: 'With an agent' })).toBeInTheDocument();
        expect(screen.getByText('Packages from $695')).toBeInTheDocument();
        expect(screen.getByText('12 homes for sale now')).toBeInTheDocument();
    });

    it('links to pages that exist only, and to the new ones once built', () => {
        mainPages = [];
        const { unmount } = render(<MainHome {...props} />);
        expect(screen.queryByRole('link', { name: 'Find an agent' })).not.toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Start with a free price estimate' })).toHaveAttribute(
            'href',
            'https://homes.soldsolo.com.au/estimate',
        );
        unmount();

        mainPages = ['agents', 'sell'];
        render(<MainHome {...props} />);
        expect(screen.getAllByRole('link', { name: 'Find an agent' }).length).toBeGreaterThan(0);
        expect(screen.getByRole('link', { name: 'Start with a free price estimate' })).toHaveAttribute('href', '/sell/privately');
        mainPages = [];
    });

    it('says who the partner is', () => {
        render(<MainHome {...props} />);
        expect(screen.getByText('SoldSolo is a marketing and listing partner of socialrealestate.ai.')).toBeInTheDocument();
    });
});
