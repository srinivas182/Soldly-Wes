import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const routerGet = vi.fn();
const formPost = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { get: (...a: unknown[]) => routerGet(...a), post: vi.fn(), delete: vi.fn() },
        usePage: () => ({
            url: '/agent/contacts',
            props: {
                auth: { user: { name: 'Sam', email: 's@example.com' } },
                currentAgency: { id: 1, name: 'Geelong', role: 'agent' },
                areas: [],
                errors: {},
                flash: { status: null },
            },
        }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                setData: (k: keyof T | ((d: T) => T), v?: unknown) =>
                    setState((d) => (typeof k === 'function' ? (k as (d: T) => T)(d) : { ...d, [k]: v })),
                post: formPost,
                processing: false,
                errors: {},
            };
        },
    };
});

import AgentContacts, { type AgentContactsProps } from './contacts';

const props: AgentContactsProps = {
    filters: { q: '', tag: '', scope: 'mine' },
    sharing: 'team',
    kinds: { buyer: 'Buyer', vendor: 'Vendor', other: 'Other' },
    tags: ['investor', 'Belmont'],
    contacts: {
        data: [
            {
                id: 3,
                name: 'Bea Buyer',
                email: 'bea@buyer.test',
                mobile: '0412 345 678',
                mobile_e164: '+61412345678',
                kind: 'buyer',
                tags: ['investor'],
                private: true,
            },
        ],
        total: 1,
        next: null,
        prev: null,
    },
    card_reader: true,
    import: null,
    call_list: [
        {
            contact: { id: 9, name: 'Eve Enquirer', mobile: '0400 000 001', mobile_e164: '+61400000001', email: null },
            score: 100,
            reasons: ['Enquired 3 hours ago and hasn’t had a reply'],
        },
    ],
};

describe('Agent contacts', () => {
    it('lists contacts with a one-tap call and who to call today', () => {
        render(<AgentContacts {...props} />);
        expect(screen.getByRole('link', { name: 'Bea Buyer' })).toHaveAttribute('href', '/agent/contacts/3');
        expect(screen.getByText('Private')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Call Bea Buyer' })).toHaveAttribute('href', 'tel:+61412345678');
        expect(screen.getByRole('link', { name: 'Who to call (1)' })).toHaveAttribute('href', '/agent/call-list'); // Sprint 56.1: the list is one tap away
        fireEvent.click(screen.getByRole('button', { name: '+ Add a contact' }));
        expect(screen.getByText(/Scan a business card/)).toBeInTheDocument();
    });

    it('switches between mine and the whole team, and filters by tag', () => {
        render(<AgentContacts {...props} />);
        fireEvent.click(screen.getByRole('button', { name: 'Whole team' }));
        expect(routerGet).toHaveBeenCalledWith('/agent/contacts', { q: '', tag: '', scope: 'team' }, expect.anything());
        fireEvent.click(screen.getByRole('button', { name: 'investor' }));
        expect(routerGet).toHaveBeenLastCalledWith('/agent/contacts', { q: '', tag: 'investor', scope: 'mine' }, expect.anything());
    });

    it('adds a contact with consent confirmed separately', () => {
        render(<AgentContacts {...props} />);
        fireEvent.click(screen.getByRole('button', { name: '+ Add a contact' }));
        fireEvent.change(screen.getByLabelText('Mobile'), { target: { value: '0412 555 111' } });
        fireEvent.click(screen.getByLabelText('They agreed to receive marketing from us'));
        expect(screen.getByLabelText('I confirm they told me so')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Save contact' }));
        expect(formPost).toHaveBeenCalledWith('/agent/contacts');
    });

    it('has no team switch when agents only see their own', () => {
        render(<AgentContacts {...props} sharing="own" />);
        expect(screen.queryByRole('button', { name: 'Whole team' })).not.toBeInTheDocument();
    });
});
