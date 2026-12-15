import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { type MediaItem, MediaManager } from './media-manager';

const photo = (over: Partial<MediaItem> = {}): MediaItem => ({
    id: 7,
    type: 'photo',
    position: 1,
    url: '/p.jpg',
    thumb: '/p-thumb.jpg',
    caption: null,
    is_hero: true,
    is_digitally_altered: false,
    checks: [],
    width: 1600,
    height: 1067,
    name: 'p.jpg',
    visibility: null,
    doc_kind: null,
    ...over,
});

const props = {
    base: '/seller/listings/abc',
    limits: { max_photos: 50, max_floor_plans: 5, max_documents: 10, max_upload_kb: 20480 },
    docKinds: {},
    state: 'draft',
    disabled: false,
    onChange: vi.fn(),
};

afterEach(() => vi.unstubAllGlobals());

describe('AI photo enhancement in the media manager', () => {
    it('offers a touch-up or a labelled clear sky and shows the cost', async () => {
        const fetchMock = vi.fn(async () => ({ ok: true, json: async () => ({ media: [], listing: {} }) }) as Response);
        vi.stubGlobal('fetch', fetchMock);
        render(<MediaManager {...props} media={[photo()]} enhance={{ kind: 'package', included: 20, left: 18 }} />);
        expect(screen.getByText(/Uses 18 of 20 left in your package/)).toBeInTheDocument();
        expect(screen.getByText(/labelled “Digitally altered”/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: /Touch up photo 1: light/ }));
        await waitFor(() =>
            expect(fetchMock).toHaveBeenCalledWith('/seller/listings/abc/media/7/enhance', expect.objectContaining({ method: 'POST' })),
        );
    });

    it('locks the label on a new sky and lets people compare and go back', () => {
        vi.stubGlobal('fetch', vi.fn());
        render(
            <MediaManager
                {...props}
                media={[photo({ is_digitally_altered: true, enhance: { status: 'done', mode: 'change', error: null, original: '/orig-thumb.jpg' } })]}
                enhance={{ kind: 'credits', per_photo: 4, left: 100 }}
            />,
        );
        expect(screen.getByText('Enhanced with a clear sky (labelled)')).toBeInTheDocument();
        expect(screen.getByRole('checkbox', { name: /I changed or styled this photo/ })).toBeDisabled();
        fireEvent.click(screen.getByRole('button', { name: 'Compare with original' }));
        expect(screen.getByRole('img', { name: 'Photo 1' })).toHaveAttribute('src', '/orig-thumb.jpg');
        expect(screen.getByRole('button', { name: 'Use original' })).toBeEnabled();
    });

    it('shows nothing about enhancement when it is switched off', () => {
        render(<MediaManager {...props} media={[photo()]} />);
        expect(screen.queryByText(/Enhance with AI/)).toBeNull();
    });
});
