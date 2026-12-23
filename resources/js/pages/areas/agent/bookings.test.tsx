import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
    router: { post: vi.fn() },
    useForm: (data: Record<string, unknown>) => ({ data, setData: vi.fn(), put: vi.fn(), transform: vi.fn(), processing: false, errors: {} }),
    usePage: () => ({
        url: '/agent/bookings',
        props: { auth: { user: { name: 'Sam', email: 's@example.com' } }, areas: [], errors: {}, flash: {} },
    }),
}));

import AgentBookings from './bookings';

const settings = {
    enabled: true,
    kinds: ['call'],
    hours: { '1': [['09:00', '17:00']] as [string, string][] },
    buffer_minutes: 10,
    travel_minutes: 20,
    notice_hours: 2,
    days_ahead: 14,
    video_link: null,
    timezone: 'Australia/Sydney',
};

describe('Agent bookings (Sprint 57.3)', () => {
    it('shows bookings first, with the booking times on demand', () => {
        render(
            <AgentBookings
                settings={settings}
                kinds={{ call: 'Phone call', appraisal: 'Appraisal' }}
                link="https://sam.example/book"
                upcoming={[
                    {
                        id: 1,
                        kind: 'Appraisal',
                        when: 'Thu 24 Dec, 10:00am',
                        starts_at: '2026-12-24T10:00:00+11:00',
                        past: false,
                        status: 'booked',
                        name: 'Srini Seller',
                        contact_id: 4,
                        address: '14 Wren St',
                        notes: null,
                        mobile: null,
                        conversation_id: null,
                    },
                ]}
            />,
        );
        expect(screen.getByText('Appraisals booked').nextSibling).toHaveTextContent('1');
        expect(screen.queryByText('Your booking times', { selector: 'h2' })).not.toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Your booking times' }));
        expect(screen.getByRole('button', { name: 'Close booking times' })).toHaveAttribute('aria-expanded', 'true');
    });
});
