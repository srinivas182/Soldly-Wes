import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@/layouts/settings/layout', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
const { put, del } = vi.hoisted(() => ({ put: vi.fn(), del: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router: { put, delete: del } }));

import PhoneNotifications from './notifications';

describe('Settings → Phone notifications (Sprint 15B.2)', () => {
    it('switches kinds and stops a phone', () => {
        render(
            <PhoneNotifications
                kinds={[
                    { key: 'enquiries', label: 'New enquiries and leads' },
                    { key: 'offers', label: 'Offers' },
                ]}
                preferences={{ enquiries: true, offers: true }}
                devices={[{ id: 4, label: 'iPhone', last_seen: '16 Dec 2026', this_one: true }]}
                push_ready={false}
            />,
        );
        expect(screen.getByRole('status')).toHaveTextContent('being set up');
        fireEvent.click(screen.getByRole('checkbox', { name: 'Offers' }));
        expect(put).toHaveBeenCalledWith('/settings/notifications', { preferences: { enquiries: true, offers: false } }, { preserveScroll: true });
        expect(screen.getByText(/iPhone \(this phone\)/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Stop notifications' }));
        expect(del).toHaveBeenCalledWith('/settings/notifications/devices/4', { preserveScroll: true });
    });
});
