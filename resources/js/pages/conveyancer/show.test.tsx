import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
const routerPut = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { put: (...a: unknown[]) => routerPut(...a) },
        usePage: () => ({ url: '/conveyancer/x', props: { auth: { user: null }, errors: {}, flash: { status: null } } }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                setData: (k: keyof T | T, v?: unknown) => setState((d) => (typeof k === 'object' ? (k as T) : { ...d, [k]: v })),
                post: (...a: unknown[]) => post(...a, data),
                reset: vi.fn(),
                processing: false,
                errors: {},
            };
        },
    };
});

import ConveyancerWorkspace, { type WorkspaceProps } from './show';

const token = 'c'.repeat(40);
const props = (over: Partial<WorkspaceProps> = {}): WorkspaceProps => ({
    token,
    verified: true,
    party: { name: 'Carla', firm: 'Harbour Conveyancing', side: 'seller', email: 'ca•••@x.test' },
    address: '12 Harbour St, Manly NSW 2095',
    state: 'NSW',
    sale: {
        status: 'open',
        status_label: 'Under contract',
        advice: { Price: '$1,250,000', Buyer: 'Bea Buyer', Inclusions: null },
        milestones: [
            {
                key: 'contract_signed',
                label: 'Contract signed by both sides',
                due_at: null,
                done_at: '2026-12-09T00:00:00Z',
                done_by: 'Carla',
                source: 'conveyancer',
                note: null,
            },
            {
                key: 'finance_approved',
                label: 'Finance approved',
                due_at: '2020-01-01T00:00:00Z',
                done_at: null,
                done_by: null,
                source: 'worked_out',
                note: null,
            },
        ],
    },
    outstanding: [],
    documents: [{ id: 5, title: 'Contract of sale', kind: 'Contract of sale', version: 1, name: 'c.pdf', at: null }],
    messages: [{ id: 1, role: 'seller', name: 'Sam', body: 'Hello', at: '2026-12-09T00:00:00Z' }],
    kinds: { contract: 'Contract of sale', other: 'Other' },
    ...over,
});

describe('Conveyancer workspace', () => {
    it('asks for the emailed code first', () => {
        render(<ConveyancerWorkspace {...props({ verified: false })} />);

        fireEvent.click(screen.getByRole('button', { name: 'Email me a code' }));
        expect(post).toHaveBeenCalledWith(`/conveyancer/${token}/code`, expect.anything(), {});
        expect(screen.queryByText('Sale advice')).not.toBeInTheDocument();
    });

    it('shows the sale advice, steps, documents and messages', () => {
        render(<ConveyancerWorkspace {...props()} />);

        expect(screen.getByText('$1,250,000')).toBeInTheDocument();
        expect(screen.queryByText('Inclusions')).not.toBeInTheDocument();
        expect(screen.getByText(/Done .* \(Carla\)/)).toBeInTheDocument();
        expect(screen.getByText(/Was due/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Mark done: Finance approved' }));
        expect(routerPut).toHaveBeenCalledWith(`/conveyancer/${token}/milestones/finance_approved`, { done: true }, expect.anything());
        expect(screen.getByRole('link', { name: 'Contract of sale (version 1)' })).toHaveAttribute('href', `/conveyancer/${token}/versions/5`);

        fireEvent.change(screen.getByLabelText('Message the seller or agent'), { target: { value: 'Exchanged today' } });
        fireEvent.click(screen.getByRole('button', { name: 'Send' }));
        expect(post).toHaveBeenCalledWith(`/conveyancer/${token}/messages`, expect.anything(), { body: 'Exchanged today' });
    });

    it('lists what the seller still needs before an offer is accepted', () => {
        render(
            <ConveyancerWorkspace
                {...props({
                    sale: null,
                    outstanding: [
                        {
                            id: 3,
                            rule: 'nsw_contract',
                            label: 'Contract for sale',
                            kind: 'contract',
                            problem: 'not uploaded',
                            when: 'before_marketing',
                        },
                    ],
                })}
            />,
        );

        expect(screen.getByText("What the seller's checklist needs")).toBeInTheDocument();
        expect(screen.getByRole('option', { name: 'Contract for sale' })).toBeInTheDocument();
    });
});
