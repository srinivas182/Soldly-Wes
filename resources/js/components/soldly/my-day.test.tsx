import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const router = vi.hoisted(() => ({ post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() }));
const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router,
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                setData: (k: string, v: unknown) => setState((d) => ({ ...d, [k]: v })),
                post,
                reset: vi.fn(),
                processing: false,
                errors: {},
            };
        },
    };
});

import { AddTask, Calendars, Earnings, MyDayTasks, NextUp, Timeline } from './my-day';

describe('My day', () => {
    it('shows the running-late text buyers will get before it is sent', () => {
        render(
            <NextUp
                next={{
                    id: 4,
                    starts_at: '2026-12-13T23:00:00Z',
                    address: '12 Harbour St',
                    booked: 3,
                    running_late: null,
                    messages: { '10': 'About 10 minutes late.', '15': 'About 15 minutes late.', '20': 'About 20 minutes late.' },
                }}
            />,
        );
        expect(screen.getByText('About 10 minutes late.')).toBeInTheDocument();
        fireEvent.click(screen.getByLabelText('15 minutes'));
        expect(screen.getByText('About 15 minutes late.')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Send it' }));
        expect(router.patch).toHaveBeenCalledWith('/agent/inspections/4', { action: 'late', minutes: 15 }, { preserveScroll: true });
    });

    it('lists tasks by when they are due and ticks them off', () => {
        render(
            <MyDayTasks
                repeats={{ none: 'Doesn’t repeat' }}
                tasks={{
                    overdue: [
                        {
                            id: 1,
                            title: 'Call Bea',
                            notes: null,
                            due_at: '2026-12-12T23:00:00Z',
                            repeat: 'weekly',
                            source: 'agent',
                            about: { label: 'Bea Lee', href: '/agency/contacts/2' },
                        },
                    ],
                    today: [],
                    later: [],
                }}
            />,
        );
        expect(screen.getByText('Overdue')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Bea Lee' })).toHaveAttribute('href', '/agency/contacts/2');
        fireEvent.click(screen.getByLabelText('Done: Call Bea'));
        expect(router.patch).toHaveBeenCalledWith('/agent/tasks/1', { action: 'done' }, { preserveScroll: true });
    });

    it('adds a task about a record', () => {
        render(
            <AddTask area="agency" about={{ type: 'contact', id: 2, label: 'Bea Lee' }} repeats={{ none: 'Doesn’t repeat', weekly: 'Every week' }} />,
        );
        fireEvent.change(screen.getByLabelText(/New task about Bea Lee/), { target: { value: 'Send the contract' } });
        fireEvent.click(screen.getByRole('button', { name: 'Add task' }));
        expect(post).toHaveBeenCalledWith('/agency/tasks', expect.objectContaining({ preserveScroll: true }));
    });

    it('offers call, text and directions on appointments, and shows take-home pay', () => {
        render(
            <>
                <Timeline
                    items={[
                        {
                            kind: 'Appraisal',
                            title: 'Ivy Moss',
                            starts_at: '2026-12-14T02:00:00Z',
                            ends_at: null,
                            where: '9 Bay St, Manly',
                            href: '/agent/pipeline/3',
                            phone: '+61412000999',
                        },
                    ]}
                />
                <Earnings
                    earnings={{
                        forecast: 0,
                        under_contract: 4000000,
                        unconditional: 0,
                        settled: 0,
                        split: 40,
                        take_home: { forecast: 0, under_contract: 1600000, unconditional: 0, settled: 0 },
                        deals: 2,
                    }}
                />
                <Calendars
                    calendars={[
                        {
                            provider: 'microsoft',
                            label: 'Microsoft 365 (Outlook)',
                            configured: false,
                            status: null,
                            email: null,
                            last_synced_at: null,
                            error: null,
                        },
                    ]}
                />
            </>,
        );
        expect(screen.getByRole('link', { name: 'Call' })).toHaveAttribute('href', 'tel:+61412000999');
        expect(screen.getByRole('link', { name: 'Directions' })).toHaveAttribute('href', expect.stringContaining('9%20Bay%20St'));
        expect(screen.getByText('$16,000')).toBeInTheDocument();
        expect(screen.getByText('Your take-home at your 40% split.')).toBeInTheDocument();
        expect(screen.getByText('Available soon')).toBeInTheDocument();
    });
});
