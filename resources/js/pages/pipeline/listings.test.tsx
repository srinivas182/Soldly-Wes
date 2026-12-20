import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import Listings from './listings';

vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    usePage: () => ({ url: '/agency/listings', props: {} }),
}));

const seller = {
    id: 'abc',
    address: '9 Pelican Parade, Seaview QLD 4000',
    seller: 'Rachel Adams',
    package: 'Plus',
    status: 'Waiting for approval',
    waiting: true,
    days: null,
    enquiries: 0,
    url: null,
};

describe('Listings', () => {
    it("lists private sellers on the agency's storefront with a way to review them", () => {
        render(
            <Listings
                area="agency"
                listings={[]}
                sellers={[seller, { ...seller, id: 'def', waiting: false, url: 'https://x.test/p/1', status: 'For sale' }]}
            />,
        );
        expect(screen.getByText('Private sellers on your storefront: 2 listings')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Review in Approvals' })).toHaveAttribute('href', '/agency/approvals');
        expect(screen.getByRole('link', { name: /View listing/ })).toHaveAttribute('href', 'https://x.test/p/1');
    });

    it('does not show the sellers section to agents, and links their listings to the Studio', () => {
        const row = {
            id: 'xyz',
            address: '9 Fig Tree Lane',
            status: 'For sale',
            agent: 'Sam Reid',
            price: null,
            days: 9,
            enquiries: 1,
            next_inspection: null,
            coach: null,
        };
        render(<Listings area="agent" listings={[row]} />);
        expect(screen.getByRole('link', { name: '9 Fig Tree Lane' })).toHaveAttribute('href', '/agent/listings/xyz/edit');
        expect(screen.queryByText(/Private sellers on your storefront/)).not.toBeInTheDocument();
    });

    it('greys out New listing for sale for assistants, with the reason (QA round 4)', () => {
        render(<Listings area="agency" listings={[]} canStartListing={false} />);
        expect(screen.queryByRole('link', { name: 'New listing for sale' })).not.toBeInTheDocument();
        expect(screen.queryByRole('link', { name: 'Start your first listing' })).not.toBeInTheDocument();
        const button = screen.getByRole('button', { name: 'New listing for sale' });
        expect(button).toHaveAttribute('aria-disabled', 'true');
        fireEvent.click(button);
        expect(screen.getByRole('status')).toHaveTextContent("You don't have permission to start a new listing. Please ask your agency principal.");
    });

    it('keeps the link for people who can start a listing', () => {
        render(<Listings area="agent" listings={[]} />);
        expect(screen.getByRole('link', { name: 'New listing for sale' })).toHaveAttribute('href', '/agent/listings/new');
    });
});
