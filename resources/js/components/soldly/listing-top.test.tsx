import { fireEvent, render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import { ListingTop } from './listing-top';

const photos = Array.from({ length: 6 }, (_, i) => ({ id: i + 1, src: `/p${i + 1}.jpg`, srcset: '', alt: `Photo ${i + 1}`, altered: false }));

describe('Listing photo strip (Sprint 67.1, Wes)', () => {
    it('glides to the chosen photo, hides the scroll bar and shows arrows only when the row overflows', () => {
        const scroll = vi.fn();
        Element.prototype.scrollIntoView = scroll;
        render(<ListingTop variant="wide" photos={photos} hasFloorPlan={false} hasVideo={false} toolbar={null} overview={null} />);

        const strip = screen.getByRole('list', { name: 'Choose a photo' });
        expect(strip.className).toContain('scroll-smooth');
        expect(strip.className).toContain('snap-x');
        expect(strip.className).toContain('[scrollbar-width:none]');
        // jsdom has no layout, so the row fits and no arrows show.
        expect(screen.queryByRole('button', { name: 'More photos' })).not.toBeInTheDocument();

        fireEvent.click(within(strip).getByRole('button', { name: 'Show photo 4' }));
        expect(scroll).toHaveBeenLastCalledWith({ behavior: 'smooth', block: 'nearest', inline: 'nearest' });
        expect(within(strip).getByRole('button', { name: 'Show photo 4' })).toHaveAttribute('aria-current', 'true');
    });

    it('fits the white surround to the thumbnails instead of a pill', () => {
        render(<ListingTop variant="wide" photos={photos} hasFloorPlan={false} hasVideo={false} toolbar={null} overview={null} />);
        const surround = screen.getByRole('list', { name: 'Choose a photo' }).closest('.bg-white\\/95');
        expect(surround?.className).not.toContain('rounded-full');
    });
});
