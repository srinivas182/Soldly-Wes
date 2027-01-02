import { fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { SendAllPhotos } from './send-all-photos';

afterEach(() => vi.unstubAllGlobals());

const files = (n: number) => Array.from({ length: n }, (_, i) => new File(['x'], `p${i}.jpg`, { type: 'image/jpeg' }));

describe('Send all your photos at once (Sprint 76.3)', () => {
    it('sends in batches of 8 to the link and thanks the photographer', async () => {
        const fetchMock = vi.fn(async (_url: string, init: RequestInit) => ({
            ok: true,
            json: async () => ({ received: (init.body as FormData).getAll('photos[]').length }),
        }));
        vi.stubGlobal('fetch', fetchMock);
        render(<SendAllPhotos token={'t'.repeat(40)} name="Sam Lee" />);
        expect(screen.getByText(/marked as from Sam Lee/)).toBeInTheDocument();
        fireEvent.change(screen.getByLabelText('Choose all the photos to send'), { target: { files: files(11) } });
        expect(await screen.findByText(/Thank you\. 11 photos are with the owner\./)).toBeInTheDocument();
        expect(fetchMock).toHaveBeenCalledTimes(2);
        expect(fetchMock.mock.calls[0][0]).toBe(`/card-help/${'t'.repeat(40)}/photos/bulk`);
    });

    it('says plainly when the link has ended', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn(async () => ({ ok: false, status: 404, json: async () => ({}) })),
        );
        render(<SendAllPhotos token={'t'.repeat(40)} name="Sam Lee" />);
        fireEvent.change(screen.getByLabelText('Choose all the photos to send'), { target: { files: files(1) } });
        expect(await screen.findByText('This link has ended. Ask the owner for a new one.')).toBeInTheDocument();
    });
});
