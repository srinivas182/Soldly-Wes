import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
const put = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { post: vi.fn(), delete: vi.fn() },
        usePage: () => ({
            url: '/renter',
            props: {
                auth: { user: null },
                errors: {},
                flash: { status: null },
                storefront: {
                    id: 1,
                    name: 'SoldSolo',
                    is_house: true,
                    primary_color: '#1F5C4A',
                    accent_color: '#1F5C4A',
                    contact: {},
                    social_links: {},
                },
            },
        }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                setData: (k: keyof T, v: unknown) => setState((d) => ({ ...d, [k]: v })),
                post: (...a: unknown[]) => post(...a, data),
                put: (...a: unknown[]) => put(...a, data),
                reset: vi.fn(),
                processing: false,
                errors: {},
            };
        },
    };
});

import RenterApplication, { type RenterProps } from './application';

const listing: NonNullable<RenterProps['listing']> = {
    url: '/property/manly-nsw-2095-x',
    address: '4 Rose Lane, Manly',
    price: '$750 per week',
    beds: 3,
    baths: 1,
    photo: null,
    slug: 'manly-nsw-2095-x',
    rent_per_week: 750,
    available_from: '2027-03-01',
    applied: false,
};

describe('renter application', () => {
    it('asks for an email first', () => {
        render(<RenterApplication listing={listing} signed_in={false} pending_email={null} applicant={null} kinds={{}} />);
        fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'rita@example.test' } });
        fireEvent.click(screen.getByRole('button', { name: 'Email me a code' }));
        expect(post).toHaveBeenCalledWith('/renter/code', { preserveScroll: true }, { email: 'rita@example.test' });
    });

    it('blocks applying until the details are complete, then sends the application', () => {
        const applicant: NonNullable<RenterProps['applicant']> = {
            email: 'rita@example.test',
            name: 'Rita Renter',
            mobile: '0412 555 666',
            profile: {},
            id_verified: true,
            id_check_available: true,
            missing: ['your income'],
            documents: [{ id: 7, kind: 'payslip', label: 'Payslip', name: 'payslip.pdf' }],
            applications: [],
        };
        const { rerender } = render(
            <RenterApplication listing={listing} signed_in pending_email={null} applicant={applicant} kinds={{ payslip: 'Payslip' }} />,
        );
        expect(screen.getByRole('button', { name: 'Send my application' })).toBeDisabled();
        expect(screen.getByText('Before you apply, add your income.')).toBeInTheDocument();
        expect(screen.getByText(/Verified. Agents and landlords see that, never your ID./)).toBeInTheDocument();

        rerender(
            <RenterApplication
                listing={listing}
                signed_in
                pending_email={null}
                applicant={{ ...applicant, missing: [] }}
                kinds={{ payslip: 'Payslip' }}
            />,
        );
        fireEvent.click(screen.getByRole('button', { name: 'Send my application' }));
        expect(post).toHaveBeenCalledWith(
            '/property/manly-nsw-2095-x/apply',
            { preserveScroll: true },
            expect.objectContaining({ move_in_on: '2027-03-01', lease_months: '12', rent_per_week: '750', document_ids: [7] }),
        );
    });
});
