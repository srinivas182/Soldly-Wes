import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
const patch = vi.fn();
const routerPost = vi.fn();
const put = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
            <a href={href} {...rest}>
                {children}
            </a>
        ),
        router: {
            get: vi.fn(),
            patch: (...a: unknown[]) => patch(...a),
            post: (...a: unknown[]) => routerPost(...a),
            put: (...a: unknown[]) => put(...a),
        },
        usePage: () => ({
            url: '/seller/inbox',
            props: { auth: { user: { name: 'Kate', email: 'kate@example.com' } }, areas: [], errors: {}, flash: { status: null } },
        }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                setData: (k: keyof T, v: unknown) => setState((d) => ({ ...d, [k]: v })),
                post: (...a: unknown[]) => post(...a, data),
                put: vi.fn(),
                reset: vi.fn(),
                processing: false,
                errors: {},
            };
        },
    };
});

import InboxPage, { listQuery, waitingText } from './inbox';

const base = {
    area: 'seller' as const,
    filters: { status: 'open', q: '' },
    counts: { open: 1, waiting: 0, done: 0, spam: 0 },
    statuses: { open: 'Needs a reply', waiting: 'Waiting on the buyer', done: 'Done', spam: 'Spam' },
    conversations: [
        {
            id: 5,
            name: 'Bea Buyer',
            subject: '12 Harbour St, Manly',
            status: 'open',
            channel: 'email',
            snippet: 'Is it still available?',
            from_buyer: true,
            waiting_minutes: 75,
            last_at: '2026-12-09T01:00:00Z',
            assignee: null,
        },
    ],
    team: [],
    channels: ['email'],
    target: 60,
};

const current = {
    id: 5,
    status: 'open',
    subject: '12 Harbour St, Manly',
    channel: 'email',
    assigned_to: null,
    waiting_minutes: 75,
    contact: { id: 1, name: 'Bea Buyer', email: 'bea@buyer.test', mobile: '0412 345 678', opted_out: false, can_market: false },
    listing: { id: 'x', address: '12 Harbour St, Manly', status: 'active' },
    messages: [
        {
            id: 1,
            direction: 'in' as const,
            channel: 'web',
            body: 'Is it still available?',
            sender: 'Bea Buyer',
            status: 'received',
            error: null,
            source: 'Storefront website',
            unverified: false,
            at: '2026-12-09T01:00:00Z',
        },
    ],
};

describe('Inbox', () => {
    it('keeps the filter when a conversation is opened (retest 31 Dec 2026)', () => {
        render(<InboxPage {...base} filters={{ status: 'waiting', q: '' }} current={null} savedReplies={[]} />);
        const link = screen.getAllByRole('link').find((a) => /\/inbox\/\d+/.test(a.getAttribute('href') ?? ''));
        expect(link?.getAttribute('href')).toMatch(/\?status=waiting$/);
        expect(listQuery({ status: 'open', q: '' })).toBe('');
        expect(listQuery({ status: 'done', q: 'Mia Lopez' })).toBe('?status=done&q=Mia+Lopez');
    });

    it('lists conversations with how long the buyer has waited', () => {
        render(<InboxPage {...base} current={null} savedReplies={[]} />);
        expect(screen.getByText('waiting 1 h')).toHaveClass('text-tone-red-fg');
        expect(screen.getByRole('tab', { name: /Needs a reply/ })).toHaveAttribute('aria-selected', 'true');
        expect(waitingText(5)).toBe('5 min');
        expect(waitingText(3000)).toBe('2 d');
    });

    it('replies with a saved reply and tells sellers their details stay private', () => {
        render(
            <InboxPage
                {...base}
                current={current}
                savedReplies={[{ id: null, title: 'Still available', body: 'x', filled: 'Hi Bea, yes it is.' }]}
            />,
        );
        expect(screen.getByText('Is it still available?', { selector: 'p' })).toBeInTheDocument();
        expect(screen.getByText(/your own email and number stay private/)).toBeInTheDocument();
        fireEvent.change(screen.getByLabelText('Insert a saved reply'), { target: { value: '0' } });
        expect(screen.getByLabelText('Your reply')).toHaveValue('Hi Bea, yes it is.');
        fireEvent.click(screen.getByRole('button', { name: 'Send' }));
        expect(post).toHaveBeenCalledWith('/seller/inbox/5/reply', expect.anything(), {
            body: 'Hi Bea, yes it is.',
            channel: 'email',
            confirm_bank_details: false,
        });
    });

    it('warns before sending bank details and shows the scam banner and buyer warnings', () => {
        render(
            <InboxPage
                {...base}
                current={{
                    ...current,
                    contact: current.contact
                        ? { ...current.contact, risk: { level: 'medium', reasons: ['Their email address is from a throwaway email service.'] } }
                        : null,
                    messages: current.messages.map((m) => ({ ...m, bank_details: true })),
                }}
                savedReplies={[]}
            />,
        );
        expect(screen.getByText('Things to check about this buyer')).toBeInTheDocument();
        expect(screen.getByText('Their email address is from a throwaway email service.')).toBeInTheDocument();
        expect(screen.getAllByText(/Never pay a deposit to bank details sent in a message/).length).toBeGreaterThan(0);
        fireEvent.change(screen.getByLabelText('Your reply'), { target: { value: 'Our BSB is 123-456, account 99887766' } });
        expect(screen.getByRole('alert')).toHaveTextContent('This message has bank details in it.');
        fireEvent.click(screen.getByLabelText(/I'm sure: send these bank details/));
        fireEvent.click(screen.getByRole('button', { name: 'Send' }));
        expect(post).toHaveBeenLastCalledWith('/seller/inbox/5/reply', expect.anything(), expect.objectContaining({ confirm_bank_details: true }));
    });

    it('adds team notes and changes the status', () => {
        render(<InboxPage {...base} current={current} savedReplies={[]} />);
        fireEvent.click(screen.getByRole('radio', { name: /Note for the team/ }));
        fireEvent.change(screen.getByLabelText('Your note'), { target: { value: 'Called her' } });
        fireEvent.click(screen.getByRole('button', { name: 'Add note' }));
        expect(post).toHaveBeenLastCalledWith('/seller/inbox/5/note', expect.anything(), {
            body: 'Called her',
            channel: 'email',
            confirm_bank_details: false,
        });
        fireEvent.change(screen.getByLabelText('Status'), { target: { value: 'done' } });
        expect(patch).toHaveBeenCalledWith('/seller/inbox/5', { status: 'done' }, { preserveScroll: true });
    });

    it('shows when the AI assistant is answering, lets the seller take over and switch it off', () => {
        render(
            <InboxPage
                {...base}
                current={{ ...current, channel: 'chat', assistant: { state: 'active', note: null } }}
                savedReplies={[]}
                assistant={{ available: true, agency_default: null, listings: [{ id: 'x', address: '12 Harbour St, Manly', enabled: true }] }}
            />,
        );
        expect(screen.getByText(/The AI assistant is answering this buyer/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Take over' }));
        expect(routerPost).toHaveBeenCalledWith('/seller/inbox/5/take-over', {}, { preserveScroll: true });
        expect(screen.getByText('AI buyer assistant: on for 1 of 1 listings')).toBeInTheDocument();
        fireEvent.click(screen.getByLabelText('12 Harbour St, Manly'));
        expect(put).toHaveBeenCalledWith('/seller/assistant', { listing: 'x', enabled: false }, { preserveScroll: true });
    });

    it('shows why the assistant handed a buyer over', () => {
        render(
            <InboxPage
                {...base}
                current={{ ...current, assistant: { state: 'handed_over', note: 'Handed to you because the buyer asked about price or an offer.' } }}
                savedReplies={[]}
            />,
        );
        expect(screen.getByText('Handed to you because the buyer asked about price or an offer.')).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Take over' })).not.toBeInTheDocument();
    });

    it('shows a team note when it is all a conversation has, not an empty "You:"', () => {
        const note = {
            ...base.conversations[0],
            id: 6,
            snippet: 'Offer entered by Jess from a call',
            from_buyer: false,
            from: 'note' as const,
            waiting_minutes: null,
        };
        render(<InboxPage {...base} conversations={[note]} current={null} savedReplies={[]} />);
        expect(screen.getByText(/Note: Offer entered by Jess/)).toBeInTheDocument();
        expect(screen.queryByText(/You:/)).not.toBeInTheDocument();
    });
});
