import { render, screen } from '@testing-library/react';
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

    it('does not show the sellers section to agents', () => {
        render(<Listings area="agent" listings={[]} />);
        expect(screen.queryByText(/Private sellers on your storefront/)).not.toBeInTheDocument();
    });
});
