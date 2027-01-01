import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({ router: { post: (...a: unknown[]) => post(...a) } }));

import { ListingDialog } from './listing-dialog';

const photos = [
    { id: 'p1', thumb: '/t1.jpg' },
    { id: 'p2', thumb: '/t2.jpg' },
];

describe('Use it in my listing (Sprint 72.7)', () => {
    it('sends the chosen photos and parts into the draft', () => {
        render(
            <ListingDialog open onClose={() => {}} base="/seller/property-card/c1" drafts={[{ id: 'l1', address: '7 Elm Court' }]} photos={photos} />,
        );
        expect(screen.getByText(/Prices, serial numbers and notes never go/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Photo 2' }));
        fireEvent.click(screen.getByLabelText(/What stays/));
        fireEvent.click(screen.getByRole('button', { name: 'Put it in my draft' }));
        expect(post).toHaveBeenCalledWith(
            '/seller/property-card/c1/to-listing',
            { listing: 'l1', photos: ['p1'], features: true, sizes: true, stays: false },
            expect.anything(),
        );
    });

    it('points to a free listing when there is no draft', () => {
        render(<ListingDialog open onClose={() => {}} base="/x" drafts={[]} photos={photos} />);
        expect(screen.getByRole('link', { name: 'Start a free listing' })).toHaveAttribute('href', '/estimate');
        expect(screen.queryByRole('button', { name: 'Put it in my draft' })).not.toBeInTheDocument();
    });
});
