import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const del = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { get: vi.fn() },
        usePage: () => ({
            url: '/admin/privacy',
            props: { auth: { user: { name: 'Ana', email: 'ana@soldly.test' } }, areas: [], errors: {}, flash: { status: null } },
        }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                setData: (k: keyof T, v: unknown) => setState((d) => ({ ...d, [k]: v })),
                delete: (...a: unknown[]) => del(...a, data),
                processing: false,
                errors: {},
            };
        },
    };
});

import PrivacyRequests from './privacy';

describe('Privacy requests', () => {
    it('only deletes after typing DELETE', () => {
        render(
            <PrivacyRequests
                q="bea@buyer.test"
                results={{
                    contacts: [
                        {
                            id: 1,
                            name: 'Bea Buyer',
                            email: 'bea@buyer.test',
                            mobile: '0412 345 678',
                            held_by: 'Private seller',
                            conversations: 2,
                            created_at: null,
                        },
                    ],
                    enquiries: 1,
                }}
            />,
        );
        expect(screen.getByText('1 older enquiry records')).toBeInTheDocument();
        const button = screen.getByRole('button', { name: 'Delete' });
        expect(button).toBeDisabled();
        fireEvent.change(screen.getByLabelText(/Type DELETE/), { target: { value: 'DELETE' } });
        fireEvent.click(button);
        expect(del).toHaveBeenCalledWith('/admin/privacy', { preserveScroll: true }, { q: 'bea@buyer.test', confirm: 'DELETE' });
    });

    it('says when nothing is held', () => {
        render(<PrivacyRequests q="x@y.test" results={{ contacts: [], enquiries: 0 }} />);
        expect(screen.getByText('Nothing found')).toBeInTheDocument();
    });

    it('shows the account, payments and website enquiries, and why deleting must wait (Sprint 20.2)', () => {
        render(
            <PrivacyRequests
                q="olivia@example.test"
                results={{
                    contacts: [],
                    enquiries: 0,
                    account: { name: 'Olivia Chen', email: 'olivia@example.test', created_at: null, listings: 1, saved_searches: 2 },
                    payments: 1,
                    website_enquiries: 1,
                    blocker: 'This person has 1 listing(s) waiting for approval, live or under offer. Withdraw them first.',
                }}
            />,
        );
        expect(screen.getByText(/Olivia Chen · olivia@example.test/)).toBeInTheDocument();
        expect(screen.getByText('1 listings as a seller · 2 saved searches')).toBeInTheDocument();
        expect(screen.getByText('1 website enquiries · 1 payments (kept five years for tax law)')).toBeInTheDocument();
        expect(screen.getByText(/Cannot delete yet: This person has 1 listing/)).toBeInTheDocument();
        fireEvent.change(screen.getByLabelText(/Type DELETE/), { target: { value: 'DELETE' } });
        expect(screen.getByRole('button', { name: 'Delete' })).toBeDisabled();
    });
});
