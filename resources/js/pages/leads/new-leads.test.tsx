import { fireEvent, render, screen, within } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import NewLeads, { countdown } from './new-leads';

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
        const [buyer, seller] = screen.getAllByRole('listitem');
        expect(within(buyer).getByRole('link', { name: /Call/ })).toHaveAttribute('href', 'tel:0412555019');
        expect(within(buyer).getByRole('link', { name: /Reply/ })).toHaveAttribute('href', '/agent/inbox/3');
        expect(within(buyer).getByRole('link', { name: 'Make a seller prospect' })).toHaveAttribute(
            'href',
            '/agent/pipeline?contact=4&conversation=3',
        );
        fireEvent.click(within(buyer).getByRole('button', { name: 'Spam' }));
        expect(post).toHaveBeenCalledWith('/agent/new-leads/conversations/3/not-a-lead', { spam: true }, { preserveScroll: true });

        fireEvent.click(within(seller).getByRole('button', { name: 'I’ve been in touch' }));
        expect(post).toHaveBeenCalledWith('/agent/pipeline/9/contacted', {}, { preserveScroll: true });
        fireEvent.click(within(seller).getByRole('button', { name: 'Not a lead' }));
        expect(post).toHaveBeenCalledWith('/agent/new-leads/deals/9/not-a-lead', {}, { preserveScroll: true });
    });

    it('says when everyone is caught up', () => {
        render(<NewLeads area="agent" agents={[]} agent={null} replyTimes={[]} items={[]} />);
        expect(screen.getByText('You’re all caught up')).toBeInTheDocument();
    });
});
