import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@/layouts/platform-layout', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));

import RentPrivately from './rent-privately';

describe('Rent out privately (Sprint 30.8)', () => {
    it('links each landlord package to buying it for a property', () => {
        render(
            <RentPrivately
                packages={[
                    {
                        slug: 'landlord-essentials',
                        name: 'Lease Essentials',
                        summary: 'On the portals',
                        price_cents: 19900,
                        is_addon: false,
                        billing_note: 'Until leased',
                        features: ['Listed on realestate.com.au'],
                        highlighted: false,
                        channels: ['website', 'rea', 'domain'],
                    },
                ]}
            />,
        );
        expect(screen.getByRole('heading', { level: 1, name: 'Rent out your property privately' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Start with Lease Essentials/ })).toHaveAttribute(
            'href',
            '/packages/buy?package=landlord-essentials',
        );
        expect(screen.getByRole('link', { name: 'List on SoldSolo for free' })).toHaveAttribute('href', '/seller/rentals/new');
    });
});
