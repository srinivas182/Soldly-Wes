import { act, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...props }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    router: { post: vi.fn() },
    usePage: () => ({ url: '/seller', props: { auth: { user: { name: 'Kate', email: 'kate@example.com' } }, currentAgency: null, areas: [] } }),
}));

import Studio, { type StudioListing } from './studio';

const listing: StudioListing = {
    id: 'l1',
    address: '12 Harbour St, Manly NSW 2095',
    category: 'residential',
    listing_type: 'sale',
    status: 'draft',
    status_label: 'Draft',
    state: 'NSW',
    sections: [
        {
            key: 'property',
            title: 'Property',
            fields: [
                {
                    key: 'property_type',
                    label: 'Property type',
                    type: 'select',
                    groups: { residential: { house: 'House', unit: 'Unit' } },
                    required: true,
                },
                { key: 'bedrooms', label: 'Bedrooms', type: 'number', required: true },
            ],
        },
        {
            key: 'features',
            title: 'Features',
            fields: [
                {
                    key: 'features',
                    label: 'What the property has',
                    type: 'features',
                    groups: { indoor: { dishwasher: 'Dishwasher', study: 'Study' } },
                },
            ],
        },
        { key: 'words', title: 'Headline and description', fields: [{ key: 'headline', label: 'Headline', type: 'text', required: true }] },
    ],
    values: { property_type: 'house', bedrooms: 3, features: ['study'], headline: null },
    price_display: null,
    warnings: [],
    missing: 'Missing: headline, description',
    photos: 2,
    has_package: true,
};

describe('Listing Studio', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        globalThis.fetch = vi.fn().mockResolvedValue({
            ok: true,
            status: 200,
            json: async () => ({ listing: { ...listing, values: { ...listing.values, bedrooms: 4 } } }),
        });
    });
    afterEach(() => vi.useRealTimers());

    it('saves typed changes after a pause, in one request', async () => {
        render(<Studio area="seller" base="/seller/listings/l1" listing={listing} canEdit lockReason={null} />);

        const bedrooms = screen.getByLabelText(/Bedrooms/);
        fireEvent.change(bedrooms, { target: { value: '4' } });
        expect(globalThis.fetch).not.toHaveBeenCalled();

        await act(async () => {
            vi.advanceTimersByTime(800);
        });
        expect(globalThis.fetch).toHaveBeenCalledTimes(1);
        const [url, init] = vi.mocked(globalThis.fetch).mock.calls[0];
        expect(url).toBe('/seller/listings/l1');
        expect(init?.method).toBe('PATCH');
        expect(JSON.parse(String(init?.body))).toEqual({ bedrooms: 4 });
    });

    it('moves through the steps and ends with what is still missing', () => {
        render(<Studio area="seller" base="/seller/listings/l1" listing={listing} canEdit lockReason={null} />);

        expect(screen.getByRole('heading', { name: 'Property' })).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: /Next: Features/ }));
        expect(screen.getByRole('checkbox', { name: 'Study' })).toBeChecked();
        fireEvent.click(screen.getByRole('button', { name: /Review/ }));
        expect(screen.getByText('headline, description')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Submit for approval' })).toBeInTheDocument();
    });

    it('locks the form while the listing waits for approval', () => {
        render(
            <Studio
                area="seller"
                base="/seller/listings/l1"
                listing={{ ...listing, status: 'pending_approval' }}
                canEdit={false}
                lockReason="Your listing is waiting for approval."
            />,
        );

        expect(screen.getByText('Your listing is waiting for approval.')).toBeInTheDocument();
        expect(screen.getByLabelText(/Bedrooms/)).toBeDisabled();
    });
});
