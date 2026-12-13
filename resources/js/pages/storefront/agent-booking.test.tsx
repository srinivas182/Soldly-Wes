import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const formPost = vi.fn();
const routerGet = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { get: (...a: unknown[]) => routerGet(...a) },
        usePage: () => ({ url: '/agents/sam-agent/book', props: { auth: { user: null }, storefront: { name: 'Geelong' }, errors: {}, flash: {} } }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return { data, setData: (k: keyof T, v: unknown) => setState((d) => ({ ...d, [k]: v })), post: formPost, processing: false, errors: {} };
        },
    };
});
vi.mock('@/layouts/storefront-layout', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));

import AgentBooking, { type AgentBookingProps } from './agent-booking';

const props: AgentBookingProps = {
    agent: { name: 'Sam Agent', site_path: '/agents/sam-agent' },
    away: null,
    kinds: [
        { key: 'call', label: 'Phone call', minutes: 15 },
        { key: 'appraisal', label: 'Appraisal at your home', minutes: 45 },
    ],
    kind: 'appraisal',
    days: [
        { date: '2027-03-15', label: 'Mon 15 Mar', slots: [{ start: '2027-03-15T00:00:00+00:00', label: '11:00am' }] },
        { date: '2027-03-16', label: 'Tue 16 Mar', slots: [{ start: '2027-03-16T03:00:00+00:00', label: '2:00pm' }] },
    ],
    timezone: 'Australia/Melbourne',
    book_url: '/agents/sam-agent/book',
};

describe('Book a time', () => {
    it('picks a day and time, asks for the address for an appraisal, and books', () => {
        render(<AgentBooking {...props} />);
        expect(screen.getByText('Times are in Melbourne time.')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Book this time' })).toBeDisabled();
        fireEvent.click(screen.getByRole('button', { name: 'Tue 16 Mar' }));
        fireEvent.click(screen.getByRole('button', { name: '2:00pm' }));
        expect(screen.getByLabelText('Address of the home')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Book this time' }));
        expect(formPost).toHaveBeenCalledWith('/agents/sam-agent/book', { preserveScroll: true });
    });

    it('switches kind by reloading the free times', () => {
        render(<AgentBooking {...props} />);
        fireEvent.click(screen.getByRole('radio', { name: /Phone call/ }));
        expect(routerGet).toHaveBeenCalledWith('/agents/sam-agent/book', { kind: 'call' }, expect.anything());
    });

    it('says who covers while the agent is away, and when online booking is off', () => {
        const { rerender } = render(
            <AgentBooking
                {...props}
                agent={{ name: 'Jo Cover', site_path: '/agents/sam-agent' }}
                away={{ name: 'Sam Agent', until: '2027-03-30' }}
            />,
        );
        expect(screen.getByText(/Sam Agent is away until 30 March 2027/)).toBeInTheDocument();
        rerender(<AgentBooking {...props} kinds={[]} />);
        expect(screen.getByText(/isn’t taking bookings online right now/)).toBeInTheDocument();
    });
});
