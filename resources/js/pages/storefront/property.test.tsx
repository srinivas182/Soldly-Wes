import { fireEvent, render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const page = {
    props: {
        auth: { user: null },
        flash: { status: null as string | null },
        storefront: { id: 1, name: 'SoldSolo Homes', tagline: null, logo_url: null, primary_color: '#1F5C4A', is_house: true, agency_name: null },
    },
};
const post = vi.fn();
const routerGet = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        usePage: () => page,
        router: { get: (...args: unknown[]) => routerGet(...args) },
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                setData: (key: keyof T, value: unknown) => setState((d) => ({ ...d, [key]: value })),
                post: (...args: unknown[]) => post(...args, data),
                processing: false,
                errors: {} as Record<string, string>,
            };
        },
    };
});

import Properties from './properties';
import Property, { type PropertyPageData } from './property';

const listing: PropertyPageData = {
    id: 'l1',
    url: '/property/manly-nsw-2095-l1',
    address: '12 Harbour St, Manly NSW 2095',
    suburb: 'Manly',
    headline: 'Sunny home near the beach',
    price: '$1,500,000',
    status: 'active',
    status_label: 'For sale',
    type: 'House',
    beds: 3,
    baths: 2,
    cars: 1,
    land: '650 m²',
    photo: null,
    photo_altered: false,
    description: 'First paragraph.\n\nSecond paragraph.',
    listing_type: 'sale',
    sale_method: 'Private treaty',
    auction_at: null,
    available_from: null,
    bond: null,
    building: null,
    ensuites: null,
    year_built: 1998,
    energy_rating: null,
    features: [{ key: 'dishwasher', label: 'Dishwasher', group: 'indoor' }],
    highlights: ['stone benchtops'],
    photos: [
        { id: 1, src: '/p/1.jpg', srcset: '/p/1-m.jpg 800w', alt: 'Front of the property', altered: false },
        { id: 2, src: '/p/2.jpg', srcset: '/p/2-m.jpg 800w', alt: 'Kitchen', altered: true },
    ],
    floor_plans: [{ id: 3, src: '/p/plan.pdf', pdf: true }],
    video: null,
    tour: null,
    documents: ['Disclosure document'],
    map: null,
    can_enquire: true,
    seller_phone: null,
    suburb_id: 7,
};

describe('Listing page', () => {
    it('shows the facts, the photos one at a time and the enquiry form', () => {
        render(<Property listing={listing} />);

        expect(screen.getByRole('heading', { level: 1, name: '12 Harbour St, Manly NSW 2095' })).toBeInTheDocument();
        expect(screen.getByText('$1,500,000')).toBeInTheDocument();
        expect(screen.getByText('3 beds')).toBeInTheDocument();
        expect(screen.getByText('Second paragraph.')).toBeInTheDocument();
        expect(screen.getByText('stone benchtops')).toBeInTheDocument();
        expect(screen.getByRole('img', { name: 'Front of the property' })).toBeInTheDocument();
        expect(screen.getByText('1 of 2')).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: 'Next photo' }));
        expect(screen.getByRole('img', { name: 'Kitchen' })).toBeInTheDocument();
        expect(screen.getByText('Digitally altered')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Floor plan 1/ })).toHaveAttribute('href', '/p/plan.pdf');
        expect(screen.getByRole('link', { name: 'Get alerts for Manly' })).toHaveAttribute('href', '/buyer-alerts?suburb=7');

        fireEvent.change(screen.getByLabelText('Your name'), { target: { value: 'Bea' } });
        fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'bea@example.test' } });
        fireEvent.click(screen.getByLabelText('Send me the contract or disclosure documents'));
        fireEvent.click(screen.getByRole('button', { name: 'Send enquiry' }));
        expect(post).toHaveBeenCalledWith(
            '/property/manly-nsw-2095-l1/enquiries',
            { preserveScroll: true },
            expect.objectContaining({ name: 'Bea', documents: true }),
        );
    });

    it('stops enquiries once sold and thanks buyers after sending', () => {
        const { unmount } = render(<Property listing={{ ...listing, status: 'sold', status_label: 'Sold', can_enquire: false }} />);
        expect(screen.getByText('This property has been sold.')).toBeInTheDocument();
        unmount();

        page.props.flash.status = 'Thanks, your enquiry has been sent. You will hear back by email.';
        render(<Property listing={listing} />);
        expect(screen.getByRole('status')).toHaveTextContent('Thanks, your enquiry has been sent.');
        page.props.flash.status = null;
    });
});

describe('Listings search', () => {
    it('lists results and searches with the filters', () => {
        render(
            <Properties
                title="Properties for sale"
                filters={{ type: 'buy', sold: false }}
                results={{ data: [listing], total: 1, current: 1, last: 1, prev: null, next: null }}
                propertyTypes={{ house: 'House' }}
            />,
        );

        expect(screen.getByText('1 property')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /12 Harbour St/ })).toHaveAttribute('href', '/property/manly-nsw-2095-l1');
        expect(within(screen.getByRole('navigation', { name: 'Listing type' })).getByRole('link', { name: 'Buy' })).toHaveAttribute(
            'aria-current',
            'page',
        );

        fireEvent.change(screen.getByLabelText('Suburb or postcode'), { target: { value: 'Manly' } });
        fireEvent.change(screen.getByLabelText('Bedrooms'), { target: { value: '3' } });
        fireEvent.click(screen.getByRole('button', { name: 'Search' }));
        expect(routerGet).toHaveBeenCalledWith('/properties', { suburb: 'Manly', beds: '3' }, { preserveScroll: true });
    });
});
