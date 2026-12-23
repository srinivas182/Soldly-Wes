import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
    router: { post: (...a: unknown[]) => post(...a), reload: vi.fn() },
    usePage: () => ({
        url: '/admin/queue',
        props: { auth: { user: { name: 'Wes', email: 'w@example.com' } }, areas: [], errors: {}, flash: {}, menuCounts: {} },
    }),
}));

import WorkQueue, { dueLabel, type QueueItem } from './queue';

const item = (over: Partial<QueueItem>): QueueItem => ({
    key: 'agency-licence-1',
    group: 'licences',
    kind: 'licence',
    title: 'Check the licence for Harbour Homes',
    detail: 'NSW NSW-12345',
    since: null,
    due: new Date(Date.now() - 2 * 86_400_000).toISOString(),
    state: 'overdue',
    href: '/admin/agencies?filter=licence',
    todo: 'Look the licence up on the state register.',
    facts: [{ label: 'Licence', value: 'NSW NSW-12345' }],
    agency_id: 1,
    action: { label: 'Mark licence verified', url: '/admin/agencies/1/licence' },
    assignee: null,
    ...over,
});

describe('HQ work queue (Sprint 59.2)', () => {
    it('reads due dates plainly', () => {
        expect(dueLabel({ state: 'overdue', due: new Date(Date.now() - 2 * 86_400_000).toISOString() })).toBe('Overdue by 2 days');
        expect(dueLabel({ state: 'today', due: new Date().toISOString() })).toBe('Due today');
        expect(dueLabel({ state: 'later', due: new Date(Date.now() + 5 * 86_400_000).toISOString() })).toBe('5 days left');
    });

    it('shows the first item in full, filters by group and acts on it', () => {
        render(
            <WorkQueue
                items={[
                    item({}),
                    item({
                        key: 'enquiry-2',
                        group: 'enquiries',
                        kind: 'enquiry',
                        title: 'Enquiry: Coastline Realty',
                        href: '/admin/enquiries',
                        action: null,
                        agency_id: null,
                        state: 'soon',
                    }),
                ]}
                groups={{ licences: 'Licences', enquiries: 'Enquiries and demos' }}
                staff={[{ id: 9, name: 'Wes' }]}
                me={9}
            />,
        );
        expect(screen.getByRole('heading', { name: 'Check the licence for Harbour Homes' })).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Mark licence verified' }));
        expect(post).toHaveBeenCalledWith('/admin/agencies/1/licence', {}, expect.anything());

        fireEvent.click(screen.getByRole('button', { name: 'Take it' }));
        expect(post).toHaveBeenLastCalledWith('/admin/queue/assign', { key: 'agency-licence-1', user_id: 9 }, expect.anything());

        fireEvent.click(screen.getByRole('button', { name: /Enquiries and demos/ }));
        expect(screen.getByRole('heading', { name: 'Enquiry: Coastline Realty' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Open Enquiries and demos/ })).toHaveAttribute('href', '/admin/enquiries');
    });

    it('says when nothing is waiting', () => {
        render(<WorkQueue items={[]} groups={{}} staff={[]} me={1} />);
        expect(screen.getByText('Nothing waiting')).toBeInTheDocument();
    });
});
