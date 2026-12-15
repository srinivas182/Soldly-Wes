import { fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { ReelDownloads, ReelSettings } from './reel-settings';

afterEach(() => vi.unstubAllGlobals());

const options = {
    photos: [
        { id: 1, thumb: '/1.jpg', altered: false },
        { id: 2, thumb: '/2.jpg', altered: true },
        { id: 3, thumb: '/3.jpg', altered: false },
    ],
    lengths: [
        { seconds: 15, photos: 5 },
        { seconds: 30, photos: 8 },
        { seconds: 60, photos: 15 },
    ],
    tracks: [{ id: 9, label: 'Morning light (Studio)' }],
    qr_available: true,
};

describe('ReelSettings', () => {
    it('reorders and takes out photos, sets length, music and QR, then saves', async () => {
        const fetchMock = vi.fn(async () => ({ ok: true, json: async () => ({ reel: { status: 'pending' } }) }));
        vi.stubGlobal('fetch', fetchMock);
        const onSaved = vi.fn();
        render(
            <ReelSettings
                base="/seller/listings/abc"
                choices={{ photo_ids: [1, 2, 3], length: 30, music: null, qr: true }}
                options={options}
                onSaved={onSaved}
            />,
        );

        expect(screen.getByLabelText('Music')).toHaveValue(''); // off by default
        fireEvent.click(screen.getByRole('button', { name: 'Move photo 2 up' }));
        fireEvent.click(screen.getByRole('button', { name: 'Take photo 3 out' }));
        fireEvent.click(screen.getByLabelText('15 seconds (up to 5 photos)'));
        fireEvent.change(screen.getByLabelText('Music'), { target: { value: '9' } });
        fireEvent.click(screen.getByLabelText('Show the agent’s Appraisal QR on the last screen'));
        fireEvent.click(screen.getByRole('button', { name: 'Save and remake the video' }));

        expect(await screen.findByText(/new video is being made/)).toBeInTheDocument();
        const [url, init] = fetchMock.mock.calls[0] as unknown as [string, RequestInit];
        expect(url).toBe('/seller/listings/abc/marketing/reel');
        expect(init.method).toBe('PUT');
        expect(JSON.parse(init.body as string)).toEqual({ photo_ids: [2, 1], length: 15, music: 9, qr: false });
        expect(onSaved).toHaveBeenCalledWith({ status: 'pending' });
        // The photo taken out can be added back.
        expect(screen.getByRole('button', { name: 'Add photo 3' })).toBeInTheDocument();
    });

    it('hides the QR choice for private sales and lists downloads for ready shapes only', () => {
        render(
            <>
                <ReelSettings
                    base="/x"
                    choices={{ photo_ids: [], length: 30, music: null, qr: true }}
                    options={{ ...options, qr_available: false }}
                    onSaved={vi.fn()}
                />
                <ReelDownloads
                    shapes={[
                        { shape: 'vertical', label: 'Vertical 9:16', size: '1080 × 1920', video: '/v', download: '/v?d=1' },
                        { shape: 'square', label: 'Square 1:1', size: '1080 × 1080', video: null, download: null },
                    ]}
                />
            </>,
        );
        expect(screen.queryByText(/Appraisal QR/)).not.toBeInTheDocument();
        expect(screen.getByText(/Using your cover photo first/)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Vertical 9:16/ })).toHaveAttribute('href', '/v?d=1');
        expect(screen.queryByText(/Square 1:1/)).not.toBeInTheDocument();
    });
});
