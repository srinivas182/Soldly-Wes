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
        expect(screen.getByText('Also 1 older enquiry records.')).toBeInTheDocument();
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
});
