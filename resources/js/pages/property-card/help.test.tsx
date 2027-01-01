import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
    router: { post: (...a: unknown[]) => post(...a), put: vi.fn(), delete: vi.fn() },
    usePage: () => ({ url: '/card-help/x', props: { auth: { user: null }, areas: [], errors: {}, flash: {}, features: {} } }),
}));

import { HelpDialog } from '@/components/soldly/property-card/help-dialog';

import Help from './help';

describe('Get help by link (Sprint 72.5)', () => {
    it('the owner chooses rooms and days and makes the link', () => {
        post.mockClear();
        render(
            <HelpDialog
                open
                onClose={() => {}}
                base="/seller/property-card/c"
                rooms={[
                    { id: 1, label: 'Kitchen' },
                    { id: 2, label: 'Laundry' },
                ]}
                links={[]}
                roles={{ photographer: 'Photographer' }}
                days={[1, 7, 30]}
            />,
        );
        expect(screen.getByText(/never your photos, prices, serial numbers, notes or other rooms/)).toBeInTheDocument();
        fireEvent.change(screen.getByPlaceholderText('Such as Tom'), { target: { value: 'Tom' } });
        fireEvent.click(screen.getByRole('button', { name: 'Laundry' }));
        fireEvent.click(screen.getByRole('button', { name: /Make the link/ }));
        expect(post).toHaveBeenCalledWith(
            '/seller/property-card/c/links',
            { name: 'Tom', role: 'photographer', rooms: [2], days: 7 },
            expect.anything(),
        );
    });

    it('the helper sees only the chosen room, and cannot change the owner’s own floor', () => {
        render(
            <Help
                link={{ name: 'Tom', until: '8 Jan, 6:29 pm', token: 'x'.repeat(40) }}
                address="9 Check Street, Lara VIC 3212"
                rooms={[
                    {
                        id: 1,
                        label: 'Kitchen',
                        long_m: null,
                        wide_m: null,
                        ceiling_m: null,
                        area_m2: null,
                        area: null,
                        floor: 'Timber',
                        walls: null,
                        bench: null,
                        has_bench: true,
                        mine: [],
                        photos: [],
                        things: [],
                    },
                ]}
                choices={{ floors: ['Timber', 'Carpet'], walls: ['Plaster'], benches: ['Laminate'], things: ['Oven'], powerSources: ['Gas'] }}
            />,
        );
        expect(screen.getByText('9 Check Street, Lara VIC 3212')).toBeInTheDocument();
        expect(screen.getByText('Floor:')).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Carpet' })).not.toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Plaster' })).toBeInTheDocument();
    });
});
