import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const routerPost = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { post: (...a: unknown[]) => routerPost(...a) },
        usePage: () => ({
            url: '/agent/contacts/3',
            props: { auth: { user: { name: 'Sam', email: 's@example.com' } }, areas: [], errors: {}, flash: { status: null } },
        }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return { data, setData: (k: keyof T, v: unknown) => setState((d) => ({ ...d, [k]: v })), patch: vi.fn(), processing: false, errors: {} };
        },
    };
});

import AgentContact, { type AgentContactProps } from './contact';

const props: AgentContactProps = {
    contact: {
        id: 3,
        name: 'Bea Buyer',
        email: 'bea@buyer.test',
        mobile: '0412 345 678',
        mobile_e164: '+61412345678',
        phone: null,
        address: null,
        kind: 'buyer',
        tags: ['investor'],
        notes: null,
        private: false,
        mine: true,
        agent: 'Sam Agent',
        opted_out: false,
        sms_opted_out: true,
    },
    kinds: { buyer: 'Buyer', vendor: 'Vendor' },
    outcomes: { answered: 'Spoke to them', no_answer: 'No answer' },
    consents: [],
    timeline: [
        { at: '2026-12-13T01:00:00Z', kind: 'call', title: 'Call: spoke to them (Sam Agent)', detail: 'Second look Saturday', href: null },
        { at: '2026-12-12T01:00:00Z', kind: 'message', title: 'Website enquiry from them', detail: 'Still for sale?', href: '/agent/inbox/7' },
    ],
};

describe('Agent contact', () => {
    it('calls in a tap, then logs what happened', () => {
        render(<AgentContact {...props} />);
        expect(screen.queryByRole('link', { name: 'Text Bea Buyer' })).not.toBeInTheDocument(); // replied STOP
        fireEvent.click(screen.getByRole('link', { name: 'Call Bea Buyer' }));
        fireEvent.click(screen.getByRole('button', { name: 'Spoke to them' }));
        expect(routerPost).toHaveBeenCalledWith('/agent/contacts/3/activities', { kind: 'call', outcome: 'answered', body: '' }, expect.anything());
    });

    it('shows the timeline with links', () => {
        render(<AgentContact {...props} />);
        expect(screen.getByText('Call: spoke to them (Sam Agent)')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Website enquiry from them' })).toHaveAttribute('href', '/agent/inbox/7');
        expect(screen.getByLabelText(/Private/)).not.toBeChecked();
    });
});
