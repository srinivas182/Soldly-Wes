import { fireEvent, render, screen, within } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import NewLeads, { countdown, personLabel, sortLeads } from './new-leads';

const { post, get } = vi.hoisted(() => ({ post: vi.fn(), get: vi.fn() }));

vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@/components/soldly/flash-status', () => ({ FlashStatus: () => null }));
vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    router: { post, get },
}));

const base = {
    source: 'Storefront',
    agent: 'Sam Reid',
    email: 'x@y.test',
    received: '20 minutes ago',
    received_at: '2026-12-20T10:00:00+11:00',
    overdue: false,
    contact_id: 4,
};

describe('New leads (Sprint 50.4)', () => {
    beforeEach(() => vi.clearAllMocks());

    it('counts down to the reply deadline, and says when it is overdue', () => {
        const now = new Date('2026-12-20T10:00:00Z').getTime();
        expect(countdown('2026-12-20T10:12:00Z', now)).toEqual({ text: 'Reply in 12 min', late: false });
        expect(countdown('2026-12-20T13:00:00Z', now)).toEqual({ text: 'Reply in 3 h', late: false });
        expect(countdown('2026-12-20T09:55:00Z', now)).toEqual({ text: 'Overdue by 5 min', late: true });
        expect(countdown(null, now)).toBeNull();
    });

    it('sorts by due time or by newest, and labels people by role (Sprint 61.1)', () => {
        const a = { overdue: false, due_at: '2026-12-24T10:00:00Z', received_at: '2026-12-24T01:00:00Z', key: 'a' };
        const b = { overdue: false, due_at: '2026-12-24T09:00:00Z', received_at: '2026-12-23T01:00:00Z', key: 'b' };
        const c = { overdue: true, due_at: '2026-12-24T11:00:00Z', received_at: '2026-12-22T01:00:00Z', key: 'c' };
        expect(sortLeads([a, b, c], 'due').map((x) => x.key)).toEqual(['c', 'b', 'a']);
        expect(sortLeads([a, b, c], 'newest').map((x) => x.key)).toEqual(['a', 'b', 'c']);
        expect(personLabel({ name: 'Priya Shah', role: 'principal' })).toBe('Priya Shah (principal)');
        expect(personLabel({ name: 'Sam Doyle', role: 'agent' })).toBe('Sam Doyle');
    });

    it('keeps the filters when one person has no leads, and offers the right next action (Sprint 61.1)', () => {
        render(<NewLeads area="agency" agents={[{ id: 5, name: 'Aisha Khan', role: 'agent' }]} agent={5} replyTimes={[]} items={[]} />);
        expect(screen.getByText(/No leads waiting for Aisha Khan/)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Show everyone' })).toHaveAttribute('href', '/agency/new-leads');
        expect(screen.getByRole('option', { name: 'Everyone' })).toBeInTheDocument();
    });

    it('opens the existing prospect instead of making another (Sprint 61.1)', () => {
        render(
            <NewLeads
                area="agency"
                agents={[]}
                agent={null}
                replyTimes={[]}
                items={[
                    {
                        ...base,
                        key: 'message-8',
                        phone: null,
                        message: null,
                        due_at: null,
                        type: 'message',
                        label: 'Message',
                        name: 'Sam Seller',
                        about: 'Website message',
                        open: '/agency/inbox/8',
                        deal_id: null,
                        conversation_id: 8,
                        contact_id: 4,
                        intent: 'seller',
                        prospect_deal_id: 12,
                    },
                ]}
            />,
        );
        expect(screen.getByRole('link', { name: 'Open seller prospect' })).toHaveAttribute('href', '/agency/pipeline?deal=12');
        expect(screen.queryByRole('link', { name: 'Make a seller prospect' })).toBeNull();
        expect(screen.queryByRole('button', { name: 'Save as a buyer' })).toBeNull();
    });

    it('lists buyer enquiries and seller prospects with one-tap actions', () => {
        render(
            <NewLeads
                area="agent"
                agents={[]}
                agent={null}
                replyTimes={[]}
                items={[
                    {
                        ...base,
                        key: 'buyer-3',
                        type: 'buyer',
                        label: 'Buyer enquiry',
                        name: 'Chloe Martin',
                        about: '14 Pakington St',
                        phone: '0412 555 019',
                        message: 'Is the deck north-facing?',
                        due_at: null,
                        open: '/agent/inbox/3',
                        deal_id: null,
                        conversation_id: 3,
                    },
                    {
                        ...base,
                        key: 'seller-9',
                        type: 'seller',
                        label: 'Seller prospect',
                        name: 'Kim Park',
                        about: '12 Wren St',
                        phone: null,
                        message: null,
                        due_at: null,
                        open: '/agent/pipeline?deal=9',
                        deal_id: 9,
                        conversation_id: null,
                    },
                ]}
            />,
        );
        // The first lead is open on the right; the list holds both.
        expect(screen.getAllByRole('listitem')).toHaveLength(2);
        const detail = () => screen.getByRole('region', { name: /^Lead:/ });
        expect(within(detail()).getByRole('link', { name: /Call 0412 555 019/ })).toHaveAttribute('href', 'tel:0412555019');
        expect(within(detail()).getByRole('link', { name: /Reply/ })).toHaveAttribute('href', '/agent/inbox/3');
        // Sprint 61.1 (QA): a buyer is offered "Save as a buyer", not "Make a seller prospect".
        expect(within(detail()).queryByRole('link', { name: 'Make a seller prospect' })).toBeNull();
        fireEvent.click(within(detail()).getByRole('button', { name: 'Save as a buyer' }));
        expect(post).toHaveBeenCalledWith('/agent/new-leads/conversations/3/buyer', {}, { preserveScroll: true });
        expect(within(detail()).getByText('Answer their question, then offer an inspection time.')).toBeInTheDocument();
        fireEvent.click(within(detail()).getByRole('button', { name: 'Spam' }));
        expect(post).toHaveBeenCalledWith('/agent/new-leads/conversations/3/not-a-lead', { spam: true }, { preserveScroll: true });

        fireEvent.click(screen.getByRole('button', { name: /Kim Park/ }));
        expect(detail()).toHaveAccessibleName('Lead: Kim Park');
        fireEvent.click(within(detail()).getByRole('button', { name: 'I’ve been in touch' }));
        expect(post).toHaveBeenCalledWith('/agent/pipeline/9/contacted', {}, { preserveScroll: true });
        fireEvent.click(within(detail()).getByRole('button', { name: 'Not a lead' }));
        expect(post).toHaveBeenCalledWith('/agent/new-leads/deals/9/not-a-lead', {}, { preserveScroll: true });

        // Filter tabs (Sprint 55.1).
        fireEvent.click(screen.getByRole('button', { name: /^Sellers/ }));
        expect(screen.getAllByRole('listitem')).toHaveLength(1);
        expect(screen.getByRole('button', { name: /^Sellers/ })).toHaveAttribute('aria-pressed', 'true');
    });

    it('shows the numbers at the top', () => {
        render(
            <NewLeads
                area="agency"
                agents={[]}
                agent={null}
                replyTimes={[]}
                items={[]}
                stats={{ waiting: 3, due_soon: 1, overdue: 0, typical_reply: 18 }}
            />,
        );
        expect(screen.getByText('Due within an hour').nextSibling).toHaveTextContent('1');
        expect(screen.getByText('Team’s typical first reply').nextSibling).toHaveTextContent('18 min');
    });

    it('says when everyone is caught up', () => {
        render(<NewLeads area="agent" agents={[]} agent={null} replyTimes={[]} items={[]} />);
        expect(screen.getByText('You’re all caught up')).toBeInTheDocument();
    });
});
