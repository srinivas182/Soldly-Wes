import { act, fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const put = vi.fn();
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
    router: { put: (...a: unknown[]) => put(...a), post: vi.fn(), delete: vi.fn() },
    usePage: () => ({
        url: '/seller/property-card/x/rooms/1',
        props: { auth: { user: { name: 'Lucy', email: 'l@example.com' } }, areas: [], errors: {}, flash: {}, features: { property_card: true } },
    }),
}));

import PropertyCardRoom, { type RoomData } from './room';

const room: RoomData = {
    id: 1,
    kind: 'Kitchen',
    label: 'Kitchen',
    long_m: null,
    wide_m: null,
    ceiling_m: null,
    area_m2: null,
    area: null,
    floor: null,
    walls: null,
    bench: null,
    heating: [],
    window_type: null,
    window_cover: null,
    window_size: null,
    window_locks: null,
    ceiling: null,
    storage: null,
    extras: [],
    notes: null,
    has_bench: true,
    missing: ['photo', 'size', 'floor'],
};
const choices = {
    floors: ['Polished tile', 'Timber'],
    walls: ['Painted plaster'],
    benches: ['Engineered stone'],
    ceilings: ['Plaster'],
    windows: ['Aluminium'],
    covers: ['Curtains'],
    heating: ['Reverse cycle', 'None'],
    maxExtras: 20,
    maxPhotos: 20,
};

describe('A room of the Property Card (Sprint 72.2)', () => {
    it('draws the room to scale, takes a floor from a picture and saves by itself', () => {
        vi.useFakeTimers();
        render(
            <PropertyCardRoom
                card={{ id: 'x', short: '5 Example Street, Lara', category: 'residential' }}
                room={room}
                photos={[]}
                place={{ at: 3, of: 9, prev: 2, next: 4 }}
                choices={choices}
            />,
        );
        fireEvent.change(screen.getByLabelText('Long, m'), { target: { value: '5.4' } });
        fireEvent.change(screen.getByLabelText('Wide, m'), { target: { value: '4,2' } });
        expect(screen.getByRole('img', { name: /22.7 square metres/ })).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Timber' }));
        expect(screen.getByRole('button', { name: 'Timber' })).toHaveAttribute('aria-pressed', 'true');
        expect(screen.getByText('Benchtop')).toBeInTheDocument();
        act(() => vi.advanceTimersByTime(800));
        expect(put).toHaveBeenCalled();
        const sent = put.mock.calls.at(-1)?.[1] as Record<string, unknown>;
        expect(sent).toMatchObject({ long_m: 5.4, wide_m: 4.2, floor: 'Timber' });
        expect(screen.getByRole('link', { name: /Next room/ })).toHaveAttribute('href', '/seller/property-card/x/rooms/4');
        vi.useRealTimers();
    });

    it('opens More about this room with own lines', () => {
        render(
            <PropertyCardRoom
                card={{ id: 'x', short: 'A', category: 'residential' }}
                room={{ ...room, has_bench: false }}
                photos={[]}
                place={{ at: 1, of: 1, prev: null, next: null }}
                choices={choices}
            />,
        );
        expect(screen.queryByText('Benchtop')).not.toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: /More about this room/ }));
        fireEvent.click(screen.getByRole('button', { name: /Add a line/ }));
        expect(screen.getByLabelText('Line 1, what')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Back to the card' })).toBeInTheDocument();
    });

    it('lists appliances with a pin on the photo and opens the form (Sprint 72.3)', () => {
        const oven = {
            id: 7,
            room_id: 1,
            name: 'Oven',
            brand: 'Nordvik',
            model: 'OV-60',
            power: 'Electric',
            price: 1890,
            bought_on: '2024-03',
            warranty_until: '2027-03-01',
            serial: 'SN1',
            stays: true,
            pin_file_id: 'p1',
            pin_x: 0.4,
            pin_y: 0.3,
            receipt: null,
        };
        render(
            <PropertyCardRoom
                card={{ id: 'x', short: 'A', category: 'residential' }}
                room={room}
                photos={[{ id: 'p1', large: '/l.jpg', thumb: '/t.jpg' }]}
                things={oven ? [oven] : []}
                place={{ at: 1, of: 1, prev: null, next: null }}
                choices={{ ...choices, powerSources: ['Electric', 'Gas'], things: ['Oven'] }}
            />,
        );
        expect(screen.getByRole('button', { name: 'Oven in the photo' })).toHaveStyle({ left: '40%', top: '30%' });
        expect(screen.getByText('Stays')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: /Add$/ }));
        expect(screen.getByText('Add an appliance')).toBeInTheDocument();
        expect(screen.getByText(/Price and serial number are encrypted/)).toBeInTheDocument();
    });
});
