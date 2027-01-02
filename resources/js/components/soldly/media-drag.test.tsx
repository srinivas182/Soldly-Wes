import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { type MediaItem, MediaManager } from './media-manager';

const photo = (id: number, over: Partial<MediaItem> = {}): MediaItem => ({
    id,
    type: 'photo',
    position: id,
    url: `/p${id}.jpg`,
    thumb: `/p${id}-thumb.jpg`,
    caption: null,
    is_hero: id === 1,
    is_digitally_altered: false,
    checks: [],
    width: 1600,
    height: 1200,
    name: `p${id}.jpg`,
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

describe('Drag photos into place (Sprint 75.1)', () => {
    it('moves a photo by dragging its handle onto another photo and saves the new order', async () => {
        const fetchMock = vi.fn(async () => ({ ok: true, json: async () => ({ media: [], listing: {} }) }) as Response);
        vi.stubGlobal('fetch', fetchMock);
        render(<MediaManager {...props} media={[photo(1), photo(2), photo(3)]} />);
        const third = screen.getByRole('img', { name: 'Drag to move photo 3' });
        const firstCard = document.querySelector('[data-photo-index="0"]') as HTMLElement;
        document.elementFromPoint = vi.fn(() => firstCard);

        fireEvent.pointerDown(third, { pointerId: 1, button: 0, pointerType: 'touch', clientX: 500, clientY: 500 });
        fireEvent.pointerMove(third, { pointerId: 1, pointerType: 'touch', clientX: 10, clientY: 10 });
        expect(firstCard.className).toContain('ring-2');
        fireEvent.pointerUp(third, { pointerId: 1, pointerType: 'touch', clientX: 10, clientY: 10 });

        await waitFor(() => expect(fetchMock).toHaveBeenCalled());
        const [url, init] = fetchMock.mock.calls[0] as unknown as [string, RequestInit];
        expect(url).toBe('/seller/listings/abc/media/order');
        expect(JSON.parse(init.body as string)).toEqual({ type: 'photo', ids: [3, 1, 2] });
    });

    it('keeps the arrow buttons for keyboards, and says drag in the help text', () => {
        render(<MediaManager {...props} media={[photo(1), photo(2)]} />);
        expect(screen.getByText(/drag photos into the order you want/)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Move photo 2 earlier' })).toBeInTheDocument();
    });

    it('switches off the browser’s own image dragging, which would cancel ours', () => {
        render(<MediaManager {...props} media={[photo(1), photo(2)]} />);
        expect(screen.getByAltText('Photo 1')).toHaveAttribute('draggable', 'false');
    });

    it('offers no dragging with one photo', () => {
        render(<MediaManager {...props} media={[photo(1)]} />);
        expect(screen.queryByRole('img', { name: /Drag to move/ })).toBeNull();
    });
});
