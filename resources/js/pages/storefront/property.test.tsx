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
    it('shows every section: photos, facts, description, features, floor plan, location, documents and the enquiry form', () => {
        render(
            <Property
                listing={{
                    ...listing,
                    contact: { kind: 'agent', name: 'Sam Reid', title: 'Sales agent', agency: 'Northbank', photo: null, phone: '0400 000 000' },
                }}
            />,
        );

        expect(screen.getByRole('heading', { level: 1, name: '12 Harbour St, Manly NSW 2095' })).toBeInTheDocument();
        expect(screen.getByText('$1,500,000')).toBeInTheDocument();
        expect(screen.getByText('3 beds')).toBeInTheDocument();
        expect(screen.getByText('Second paragraph.')).toBeInTheDocument();
        expect(screen.getByText('stone benchtops')).toBeInTheDocument();
        expect(screen.getByRole('heading', { name: 'Inside' })).toBeInTheDocument();
        expect(screen.getAllByRole('img', { name: 'Front of the property' }).length).toBeGreaterThan(0);
        expect(screen.getByText('1 of 2')).toBeInTheDocument();
        const menu = screen.getByRole('navigation', { name: 'On this page' });
        expect(within(menu).getByRole('link', { name: 'Floor plan' })).toHaveAttribute('href', '#floor-plan');
        expect(within(menu).getByRole('link', { name: 'Documents' })).toHaveAttribute('href', '#documents');

        // All photos open full screen and step through.
        fireEvent.click(screen.getAllByRole('button', { name: /2 photos/ })[0]);
        const viewer = screen.getByRole('dialog', { name: 'All photos' });
        fireEvent.click(within(viewer).getByRole('button', { name: 'Next photo' }));
        expect(within(viewer).getByRole('img', { name: 'Kitchen' })).toBeInTheDocument();
        expect(within(viewer).getByText('Digitally altered')).toBeInTheDocument();
        fireEvent.click(within(viewer).getByRole('button', { name: 'Close photos' }));

        expect(screen.getByRole('link', { name: /Floor plan 1/ })).toHaveAttribute('href', '/p/plan.pdf');
        expect(screen.getByRole('link', { name: 'Alerts for Manly' })).toHaveAttribute('href', '/buyer-alerts?suburb=7');
        expect(screen.getByText('Sam Reid')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Show phone number' }));
        expect(screen.getByRole('link', { name: '0400 000 000' })).toHaveAttribute('href', 'tel:0400000000');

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

    it('shows an unfinished draft without empty boxes, and the buttons stay off until it is live (Sprint 51.4)', () => {
        const { container } = render(
            <Property
                listing={{
                    ...listing,
                    status: 'draft',
                    status_label: 'Draft',
                    can_enquire: false,
                    headline: null,
                    description: 'Short.',
                    photos: [],
                    floor_plans: [],
                }}
                preview={{ mode: 'frame', back: '/agency/listings/l1/edit' }}
            />,
        );
        expect(screen.getByRole('heading', { level: 1, name: '12 Harbour St, Manly NSW 2095' })).toBeInTheDocument();
        expect(screen.queryByRole('region', { name: 'Floor plan' })).toBeNull();
        expect(container.querySelector('[class*="border-dashed"]')).toBeNull();
        expect(screen.getByText('Buyers will see these buttons once it’s live.')).toBeInTheDocument();
        expect(screen.queryByText(/has been draft/)).toBeNull();
    });

    it.each([
        ['classic', 'gallery'],
        ['modern', 'split'],
        ['coastal', 'wide'],
        ['prestige', 'cinema'],
        ['rural', 'card'],
        ['rentals', 'side'],
        ['urban', 'stacked'],
        ['boutique', 'framed'],
        ['family', 'rail'],
        ['newhomes', 'project'],
    ])('the %s website design has its own top for the listing (%s)', (look, top) => {
        const photos = [1, 2, 3].map((id) => ({ id, src: `/p${id}.jpg`, srcset: '', alt: `Photo ${id}`, altered: false }));
        const { container } = render(<Property listing={{ ...listing, photos, design: { look, primary: '#123456' } }} />);
        expect(container.querySelector(`[data-top="${top}"]`)).not.toBeNull();
        expect(container.querySelector(`[data-look="${look}"]`)).not.toBeNull();
        expect(screen.getAllByRole('heading', { level: 1, name: '12 Harbour St, Manly NSW 2095' })).toHaveLength(1); // price and address once
        expect(screen.getByRole('button', { name: 'All 3 photos' })).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Show photo 2' }));
        expect(screen.getByRole('button', { name: 'Open photo full screen: Photo 2' })).toBeInTheDocument();
    });

    it('stops enquiries once sold and thanks buyers after sending', () => {
        const { unmount } = render(<Property listing={{ ...listing, status: 'sold', status_label: 'Sold', can_enquire: false }} />);
        expect(screen.getByText('This home has been sold.')).toBeInTheDocument();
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

describe('Repayments guide switch (Sprint 68.1, Wes)', () => {
    it('shows the guide by default and hides it when the agent turns it off', () => {
        const { unmount } = render(<Property listing={{ ...listing, price_guide: 1500000 }} />);
        expect(screen.getByRole('heading', { name: 'Repayments guide' })).toBeInTheDocument();
        unmount();

        render(<Property listing={{ ...listing, price_guide: 1500000, show_repayments: false }} />);
        expect(screen.queryByRole('heading', { name: 'Repayments guide' })).not.toBeInTheDocument();
        expect(within(screen.getByRole('navigation', { name: 'On this page' })).queryByRole('link', { name: 'Repayments' })).not.toBeInTheDocument();
    });

    it('opens all photos on the full-size page in a new tab', () => {
        render(<Property listing={{ ...listing, photos_url: '/property/manly-nsw-2095-l1/photos' }} />);
        expect(screen.getAllByRole('link', { name: /All 2 photos/ })[0]).toHaveAttribute('href', '/property/manly-nsw-2095-l1/photos');
    });
});
