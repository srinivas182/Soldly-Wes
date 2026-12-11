import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    router: { post: vi.fn() },
    usePage: () => ({ props: {} }),
    useForm: () => ({ data: {}, setData: vi.fn(), post: vi.fn(), processing: false, errors: {} }),
}));

import { type StorefrontInfo } from '@/types';
import { AgencyFooter } from './storefront-layout';

const storefront = {
    id: 3,
    name: 'Harbour Realty',
    agency_name: 'Harbour Realty Pty Ltd',
    tagline: null,
    logo_url: null,
    primary_color: '#123A5C',
    is_house: false,
    licence: 'Licence 12345 (NSW)',
    contact: { phone: '02 9000 1234', email: 'hello@harbour.test' },
    social_links: { facebook: 'https://facebook.com/harbour' },
    has_team: true,
    has_about: false,
    has_results: true,
    has_network: false,
    has_network_join: false,
} as unknown as StorefrontInfo;

describe('Agency storefront footer (Sprint 19.5)', () => {
    it('shows the agency, its contact details, explore and legal links, and its own columns', () => {
        render(
            <AgencyFooter
                storefront={storefront}
                contact={storefront.contact!}
                columns={[{ title: 'Areas we sell', links: [{ label: 'Seaview', href: '/properties?suburb=Seaview' }] }]}
                gnafCredit={false}
            />,
        );

        expect(screen.getByText('Harbour Realty Pty Ltd')).toBeInTheDocument();
        expect(screen.getByText('Licence 12345 (NSW)')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /02 9000 1234/ })).toHaveAttribute('href', 'tel:0290001234');
        expect(screen.getByRole('link', { name: 'Our team' })).toHaveAttribute('href', '/our-team');
        expect(screen.getByRole('link', { name: 'Results' })).toBeInTheDocument();
        expect(screen.queryByRole('link', { name: 'About us' })).not.toBeInTheDocument();
        expect(screen.getByRole('navigation', { name: 'Areas we sell' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Seaview' })).toHaveAttribute('href', '/properties?suburb=Seaview');
        expect(screen.getByRole('link', { name: 'Privacy' })).toBeInTheDocument();
        expect(screen.getByText(/Powered by SoldSolo/)).toBeInTheDocument();
    });
});
