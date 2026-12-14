import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const routerPost = vi.fn();
const formPost = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { post: (...a: unknown[]) => routerPost(...a), get: vi.fn(), reload: vi.fn() },
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setAll] = React.useState(initial);
            return {
                data,
                setData: (k: keyof T, v: unknown) => setAll((d) => ({ ...d, [k]: v })),
                errors: {},
                processing: false,
                transform: vi.fn(),
                reset: vi.fn(),
                post: (...a: unknown[]) => formPost(...a),
            };
        },
        usePage: () => ({
            url: '/agent/ideas',
            props: {
                auth: { user: { name: 'Sam', email: 'sam@example.com' }, whatsNew: 2 },
                currentAgency: { id: 1, name: 'Bay Realty', role: 'agent' },
                areas: [],
                errors: {},
                flash: { status: null },
            },
        }),
    };
});

import Ideas, { type IdeasProps } from './index';

const row = {
    id: 7,
    kind: 'idea' as const,
    title: 'Bulk text open home reminders',
    body: 'Send every attendee a reminder.',
    status: 'planned',
    status_label: 'Planned',
    status_note: 'Coming in January.',
    votes: 12,
    voted: false,
    following: false,
    mine: false,
    by: 'Wes',
    created_at: '2026-12-14T00:00:00+00:00',
};
const props: IdeasProps = { area: 'agent', sort: 'top', q: '', board: [row], building: [row], mine: [] };

describe('Ideas and problems', () => {
    beforeEach(() => {
        routerPost.mockReset();
        formPost.mockReset();
        vi.stubGlobal(
            'fetch',
            vi.fn(() => Promise.resolve({ ok: true, json: () => Promise.resolve([]) })),
        );
    });

    it('shows the board with votes, status and our answer, and votes in one tap', () => {
        render(<Ideas {...props} />);
        expect(screen.getByText('Our answer: Coming in January.')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Vote for "Bulk text open home reminders", 12 votes' }));
        expect(routerPost).toHaveBeenCalledWith('/agent/ideas/7/vote', { on: true }, { preserveScroll: true });
    });

    it('has the pinned links and the What’s new count', () => {
        render(<Ideas {...props} />);
        expect(screen.getAllByRole('link', { name: 'Share an idea or report a problem' })[0]).toHaveAttribute('href', '/agent/ideas');
        expect(screen.getAllByRole('link', { name: /What’s new/ })[0]).toHaveAttribute('href', '/agent/whats-new');
        expect(screen.getAllByText('2')[0]).toBeInTheDocument();
    });

    it('asks for different things for an idea and a problem', () => {
        render(<Ideas {...props} />);
        expect(screen.getByText('How would it help you?')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('radio', { name: 'Something isn’t working' }));
        expect(screen.getByText('What were you doing, and what happened?')).toBeInTheDocument();
        expect(screen.getByText(/Never your contacts or listings/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Send it to the team' }));
        expect(formPost).toHaveBeenCalledWith('/agent/ideas', expect.objectContaining({ forceFormData: true }));
    });

    it('shows what we are building and your own ideas', () => {
        render(<Ideas {...props} />);
        fireEvent.click(screen.getByRole('tab', { name: 'Yours' }));
        expect(screen.getByText('You haven’t sent anything yet.')).toBeInTheDocument();
    });

    it('shows AI credits, the founding badge, and asks before thanking publicly (Sprint 35.2)', () => {
        const mine = [
            {
                ...row,
                id: 9,
                mine: true,
                status: 'shipped',
                status_label: 'Shipped',
                shoutout: 'asked',
                shoutout_post: 'Thank you, Sam, for the idea.',
            },
        ];
        render(
            <Ideas
                {...props}
                mine={mine}
                credits={{
                    balance: 50,
                    founding: true,
                    history: [
                        {
                            at: '2026-12-14T00:00:00+00:00',
                            amount: 50,
                            reason: 'idea_shipped',
                            note: 'Vendor report by text',
                            expires_at: '2027-12-14T00:00:00+00:00',
                        },
                    ],
                }}
            />,
        );
        expect(screen.getByText('50')).toBeInTheDocument();
        expect(screen.getByText('Founding contributor')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('tab', { name: 'Yours' }));
        expect(screen.getByText('“Thank you, Sam, for the idea.”')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Yes, post it' }));
        expect(routerPost).toHaveBeenCalledWith('/agent/ideas/9/shoutout', { yes: true }, { preserveScroll: true });
    });
});
