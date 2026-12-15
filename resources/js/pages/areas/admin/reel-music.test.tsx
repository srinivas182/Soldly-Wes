import { render, screen } from '@testing-library/react';
import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: { flash: { status: null }, errors: {} } }),
    useForm: <T extends object>(initial: T) => {
        const [data, set] = useState(initial);
        return {
            data,
            setData: (k: keyof T, v: unknown) => set({ ...data, [k]: v }),
            post: vi.fn(),
            put: vi.fn(),
            reset: vi.fn(),
            processing: false,
            errors: {},
        };
    },
}));

import ReelMusic from './reel-music';

describe('Music for listing videos (Sprint 46.2)', () => {
    it('asks for a licence note and confirmation, and lists tracks with a player', () => {
        render(
            <ReelMusic
                tracks={[
                    {
                        id: 1,
                        name: 'Morning light',
                        artist: 'Studio',
                        licence: 'Bought from a library',
                        active: true,
                        size: 2.1,
                        listen: '/m.m4a',
                        added: '2026-12-15',
                    },
                ]}
            />,
        );
        expect(screen.getAllByLabelText('Where it came from and its licence')).toHaveLength(2);
        expect(screen.getByLabelText(/HQ has the right to use this track/)).not.toBeChecked();
        expect(screen.getByLabelText('Listen to Morning light')).toHaveAttribute('src', '/m.m4a');
        expect(screen.getByLabelText('Owners can choose it')).toBeChecked();
    });

    it('says videos have no sound until music is added', () => {
        render(<ReelMusic tracks={[]} />);
        expect(screen.getByText(/made without sound until you add some/)).toBeInTheDocument();
    });
});
