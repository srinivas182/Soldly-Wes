import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
const { put, setData } = vi.hoisted(() => ({ put: vi.fn(), setData: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
    useForm: (data: Record<string, string>) => ({
        data,
        setData,
        put,
        processing: false,
        errors: { apple_team_id: 'The Apple Team ID is 10 letters and numbers.' },
    }),
}));

import PhoneApps from './phone-apps';

describe('Admin → Phone apps (Sprint 15B.4)', () => {
    it('shows what is set up, the ids form with errors, and the store kit', () => {
        render(
            <PhoneApps
                ids={{ app_id: 'au.com.soldly.app', android_sha256: '', apple_team_id: 'x' }}
                checks={[
                    { label: 'App id (the same in both stores)', ok: true },
                    { label: 'Phone notifications (Firebase service account in the server .env)', ok: false },
                ]}
                phones={{ ios: 2, android: 5 }}
                kit={{
                    name: 'Soldly',
                    subtitle: 'Sell, list and manage homes',
                    description: 'For agents.',
                    keywords: 'real estate',
                    category: 'Business',
                    support_url: 'https://soldly.com.au/contact',
                    privacy_url: 'https://soldly.com.au/privacy',
                    privacy: [{ data: 'Device push token', why: 'Sending your notifications', linked: true, tracking: false }],
                    screens: ['Agent: My day'],
                    review_notes: 'Purchases are not made in the app.',
                    owner_steps: ['Firebase project (free).'],
                }}
            />,
        );
        expect(screen.getByText('Set up: 1 of 2')).toBeInTheDocument();
        expect(screen.getByText(/2 iPhone, 5 Android/)).toBeInTheDocument();
        expect(screen.getByText('The Apple Team ID is 10 letters and numbers.')).toBeInTheDocument();
        expect(screen.getByRole('row', { name: /Device push token Sending your notifications Yes No/ })).toBeInTheDocument();
        fireEvent.submit(screen.getByRole('button', { name: 'Save' }));
        expect(put).toHaveBeenCalledWith('/admin/phone-apps', { preserveScroll: true });
    });
});
