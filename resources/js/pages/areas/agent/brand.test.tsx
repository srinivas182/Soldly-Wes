import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@/components/soldly/flash-status', () => ({ FlashStatus: () => null }));
vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        usePage: () => ({ url: '/agent/brand', props: { flash: { status: null }, errors: {} } }),
        useForm: <T,>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return { data, setData: (k: keyof T, v: unknown) => setState((d) => ({ ...d, [k]: v })), post: vi.fn(), processing: false, errors: {} };
        },
    };
});

import AgentBrand from './brand';

describe('My brand', () => {
    it('lets agents add their own licence, needed for Get Help jobs', () => {
        render(
            <AgentBrand
                profile={{
                    title: 'Sales agent',
                    phone: null,
                    tagline: null,
                    photo_url: null,
                    pending_photo_url: null,
                    licence_number: null,
                    licence_state: 'QLD',
                }}
                approveHeadshots={false}
                brand={{ name: 'Northbank Property' } as never}
                signature="<p>Sam Reid</p>"
            />,
        );
        expect(screen.getByRole('group', { name: 'Your licence or registration' })).toBeInTheDocument();
        expect(screen.getByLabelText('Number')).toHaveValue('');
        expect(screen.getByLabelText('State')).toHaveValue('QLD');
    });
});
