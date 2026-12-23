import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
        usePage: () => ({
            url: '/agency/contacts',
            props: {
                auth: { user: { name: 'Pat', email: 'p@example.com' } },
                currentAgency: { id: 1, name: 'Harbour', role: 'principal' },
                areas: [],
                errors: {},
                flash: { status: null },
            },
        }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                setData: (k: keyof T, v: unknown) => setState((d) => ({ ...d, [k]: v })),
                post: vi.fn(),
                reset: vi.fn(),
                processing: false,
                errors: {},
            };
        },
    };
});

import Contacts from './contacts';

describe('Contacts', () => {
    it('shows contacts with their marketing status', () => {
        render(
            <Contacts
                filters={{ q: '', kind: '' }}
                kinds={{ buyer: 'Buyer', vendor: 'Vendor', other: 'Other' }}
                contacts={{
                    data: [
                        {
                            id: 1,
                            name: 'Bea Buyer',
                            email: 'bea@buyer.test',
                            mobile: '0412 345 678',
                            kind: 'buyer',
                            marketing: true,
                            opted_out: false,
                        },
                    ],
                    total: 1,
                    next: null,
                    prev: null,
                }}
                preview={null}
                history={[]}
            />,
        );
        expect(screen.getByText('Bea Buyer')).toBeInTheDocument();
        expect(screen.getByText(/^1 person: buyers, sellers and others/)).toBeInTheDocument();
        expect(screen.getByText('Agreed')).toBeInTheDocument();
        // Sprint 55.4: choosing a person opens the side panel with their actions.
        fireEvent.click(screen.getByText('Bea Buyer'));
        expect(screen.getByRole('region', { name: 'Contact: Bea Buyer' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Open full page' })).toHaveAttribute('href', expect.stringMatching(/^\/agency\/contacts\/\d+$/));
        expect(screen.getByRole('link', { name: /Export/ })).toHaveAttribute('href', '/agency/contacts/export');
    });

    it('shows the dry run with matched columns before importing', () => {
        render(
            <Contacts
                filters={{ q: '', kind: '' }}
                kinds={{ buyer: 'Buyer' }}
                contacts={{ data: [], total: 0, next: null, prev: null }}
                preview={{
                    id: 3,
                    source: 'rex.csv',
                    columns: { email: 'Email', mobile: null },
                    fields: ['email', 'mobile'],
                    headers: ['Email', 'Phone'],
                    counts: { new: 2, merge: 1, skip: 1, marketing: 1 },
                    total: 4,
                    rows: [
                        { row: 2, name: 'Bea', email: 'bea@buyer.test', mobile: null, kind: 'buyer', marketing: true, action: 'new', reason: null },
                    ],
                }}
                history={[]}
            />,
        );
        expect(screen.getByText(/2 new, 1 merged, 1 skipped of 4/)).toBeInTheDocument();
        expect(screen.getByLabelText('Email')).toHaveValue('Email');
        expect(screen.getByRole('button', { name: 'Import 3 contacts' })).toBeInTheDocument();
    });
});
