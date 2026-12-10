import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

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
        router: { put: vi.fn() },
        usePage: () => ({
            url: '/seller/listings/x/contract',
            props: { auth: { user: { name: 'Sam', email: 's@x.test' } }, areas: [], errors: {}, flash: { status: null } },
        }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                setData: (k: keyof T, v: unknown) => setState((d) => ({ ...d, [k]: v })),
                put: (...a: unknown[]) => put(...a, data),
                processing: false,
                errors: {},
            };
        },
    };
});

import ContractPage from './contract';

const listing = { id: 'l1', address: '12 Harbour St, Manly', state: 'NSW' };

describe('contract of sale page', () => {
    it('offers the bundle at checkout, or says it is coming soon', () => {
        const { rerender } = render(
            <ContractPage
                listing={listing}
                bundle={{ label: 'Contract for sale', price_cents: 66000 }}
                available
                partner="Wes Gelong"
                contract={null}
            />,
        );
        expect(screen.getByText(/prepared by Wes Gelong/)).toBeInTheDocument();
        expect(screen.getByText(/goes live the moment it’s in/)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Add it at checkout' })).toHaveAttribute('href', '/seller/listings/l1/package');

        rerender(
            <ContractPage
                listing={listing}
                bundle={{ label: 'Contract for sale', price_cents: 66000 }}
                available={false}
                partner="Wes Gelong"
                contract={null}
            />,
        );
        expect(screen.getByText('Available soon.')).toBeInTheDocument();
    });

    it('asks for the owners and shows progress', () => {
        render(
            <ContractPage
                listing={listing}
                bundle={{ label: 'Contract for sale', price_cents: 66000 }}
                available
                partner="Wes Gelong"
                contract={{
                    status: 'needs_details',
                    label: 'Waiting for your details',
                    owners: [],
                    title_reference: null,
                    notes: null,
                    ordered_at: null,
                    started_at: null,
                    due_at: null,
                    ready_at: null,
                    items: [{ label: 'Contract for sale, with the prescribed documents', done: false }],
                }}
            />,
        );
        expect(screen.getByText('Progress: Waiting for your details')).toBeInTheDocument();
        fireEvent.change(screen.getByLabelText('Owner 1'), { target: { value: 'Sam Seller' } });
        fireEvent.change(screen.getByLabelText('Owner 2'), { target: { value: 'Jo Seller' } });
        expect(screen.getByLabelText('Owner 3')).toBeInTheDocument(); // a new empty row appears
        fireEvent.click(screen.getByRole('button', { name: 'Send to the conveyancer' }));
        expect(put).toHaveBeenCalledWith(
            '/seller/listings/l1/contract',
            { preserveScroll: true },
            expect.objectContaining({ owners: ['Sam Seller', 'Jo Seller', ''] }),
        );
    });
});
