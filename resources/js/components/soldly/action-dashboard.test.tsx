import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
}));

import { TodayActions, TodayInspections, waitedFor, WaitingList, WeekTiles } from './action-dashboard';

describe('Action dashboard', () => {
    it('lists today’s actions, each linking to where it gets done', () => {
        render(
            <TodayActions
                actions={[
                    {
                        key: 'reply',
                        tone: 'red',
                        title: 'Reply to 2 buyers',
                        detail: 'Waiting longest: Bea, 2 h',
                        href: '/seller/inbox?status=open',
                        label: 'Reply',
                    },
                    {
                        key: 'inspection-4',
                        tone: 'blue',
                        title: 'Sat 12 Dec, 11:00am: 3 people booked',
                        detail: null,
                        href: '/seller/inspections/4',
                        label: "See who's coming",
                    },
                ]}
            />,
        );
        expect(screen.getByRole('link', { name: 'Reply: Reply to 2 buyers' })).toHaveAttribute('href', '/seller/inbox?status=open');
        expect(screen.getByRole('link', { name: /See who's coming/ })).toHaveAttribute('href', '/seller/inspections/4');
        expect(screen.getByText('Waiting longest: Bea, 2 h')).toBeInTheDocument();
    });

    it('says when there is nothing to do', () => {
        render(<TodayActions actions={[]} />);
        expect(screen.getByText('All done for now')).toBeInTheDocument();
    });

    it('compares the week with the week before', () => {
        render(
            <WeekTiles
                week={{ views: 150, views_before: 100, portal_views: 40, saves: 3, enquiries: 4, enquiries_before: 8, attendees: 6, feedback: 2 }}
            />,
        );
        expect(screen.getByText('+50% on last week')).toBeInTheDocument();
        expect(screen.getByText('-50% on last week')).toBeInTheDocument();
        expect(screen.getByText('40 · 3')).toBeInTheDocument();
        expect(screen.getByText('2 gave feedback')).toBeInTheDocument();
    });

    it('shows who has waited longest and today’s inspections by agent', () => {
        render(
            <>
                <WaitingList
                    area="agency"
                    waiting={[{ id: 9, name: 'Bea Buyer', listing: '12 Harbour St', minutes: 300, assistant: true, href: '/agency/inbox/9' }]}
                />
                <TodayInspections
                    groups={[
                        {
                            host: 'Sam Agent',
                            inspections: [{ id: 1, when: 'Thu 10 Dec, 11:00am', address: '3 Elm Ct', booked: 1, href: '/agency/inspections/1' }],
                        },
                    ]}
                />
            </>,
        );
        expect(screen.getByRole('link', { name: 'Bea Buyer' })).toHaveAttribute('href', '/agency/inbox/9');
        expect(screen.getByText('5 h')).toBeInTheDocument();
        expect(screen.getByText(/Handed over by the AI assistant/)).toBeInTheDocument();
        expect(screen.getByText('Sam Agent')).toBeInTheDocument();
        expect(screen.getByText('3 Elm Ct · 1 booked')).toBeInTheDocument();
        expect(waitedFor(3000)).toBe('2 d');
    });
});
