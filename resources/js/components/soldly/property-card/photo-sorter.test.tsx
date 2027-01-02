import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

const router = vi.hoisted(() => ({ post: vi.fn(), reload: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router }));

import { PhotoSorter, type WaitingPhoto } from './photo-sorter';

const rooms = [
    { id: 11, label: 'Kitchen' },
    { id: 12, label: 'Living' },
];
const waiting: WaitingPhoto[] = [
    {
        id: 'a'.repeat(26),
        thumb: '/a.jpg',
        room: '11',
        caption: 'Kitchen island',
        note: 'Stone benchtop.',
        label: false,
        appliance: null,
        sorted: true,
    },
    { id: 'b'.repeat(26), thumb: '/b.jpg', room: null, caption: 'Dishwasher label', note: null, label: true, appliance: 'Dishwasher', sorted: true },
];

afterEach(() => {
    vi.unstubAllGlobals();
    vi.clearAllMocks();
});

describe('Add all your photos (Sprint 76.1)', () => {
    it('uploads in batches of 8 with progress, then reloads the waiting photos', async () => {
        const fetchMock = vi.fn(async () => ({ ok: true, json: async () => ({ added: 8, ai: true }) }));
        vi.stubGlobal('fetch', fetchMock);
        render(<PhotoSorter base="/seller/property-card/x" rooms={rooms} roomKinds={['Laundry']} waiting={[]} ai />);
        const files = Array.from({ length: 10 }, (_, i) => new File(['x'], `p${i}.jpg`, { type: 'image/jpeg' }));
        fireEvent.change(screen.getByLabelText('Choose all your photos'), { target: { files } });
        await waitFor(() => expect(router.reload).toHaveBeenCalled());
        expect(fetchMock).toHaveBeenCalledTimes(2); // 8 + 2
        expect((fetchMock.mock.calls[0] as unknown as [string])[0]).toBe('/seller/property-card/x/photos/bulk');
    });

    it('shows the AI’s rooms, captions and labels, and puts the photos in their rooms once every one has a room', () => {
        render(<PhotoSorter base="/seller/property-card/x" rooms={rooms} roomKinds={['Laundry']} waiting={waiting} ai />);
        expect(screen.getByText('Check where they go (2 photos)')).toBeInTheDocument();
        expect(screen.getByLabelText('Room for photo 1')).toHaveValue('11');
        expect(screen.getByLabelText('Caption for photo 1')).toHaveValue('Kitchen island');
        expect(screen.getByText(/the dishwasher's label/)).toBeInTheDocument();
        const put = screen.getByRole('button', { name: /Put them in their rooms/ });
        expect(put).toBeDisabled();
        expect(screen.getByText('Choose a room for 1 photo first.')).toBeInTheDocument();

        fireEvent.change(screen.getByLabelText('Room for photo 2'), { target: { value: 'new:Laundry' } });
        fireEvent.click(put);
        expect(router.post).toHaveBeenCalledWith(
            '/seller/property-card/x/photos/place',
            {
                items: [
                    { file: 'a'.repeat(26), room: '11', caption: 'Kitchen island', note: 'Stone benchtop.' },
                    { file: 'b'.repeat(26), room: 'new:Laundry', caption: 'Dishwasher label', note: null },
                ],
            },
            expect.anything(),
        );
    });
});
