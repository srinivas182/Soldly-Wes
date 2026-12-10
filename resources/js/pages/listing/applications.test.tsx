import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
const routerPost = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { post: (...a: unknown[]) => routerPost(...a) },
        usePage: () => ({
            url: '/agency/listings/x/applications',
            props: { auth: { user: { name: 'Al', email: 'a@x.test' } }, areas: [], errors: {}, flash: { status: null } },
        }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                setData: (k: keyof T, v: unknown) => setState((d) => ({ ...d, [k]: v })),
                post: (...a: unknown[]) => post(...a, data),
                processing: false,
                errors: {},
            };
        },
    };
});

import Applications, { type ApplicationRow } from './applications';

const row = (over: Partial<ApplicationRow>): ApplicationRow => ({
    id: 1,
    status: 'submitted',
    label: 'Sent',
    decided_at: null,
    decision_message: null,
    references: 1,
    handoffs: [],
    details: { name: 'Ann Able', adults: [{ name: 'Ann Able' }], children: 0, pets: [], income_per_week: 2800 },
    move_in_on: '2027-01-01',
    lease_months: 12,
    rent_per_week: 800,
    message: null,
    id_verified: true,
    submitted_at: null,
    income_ratio: 3.5,
    documents: [],
    ...over,
});

const listing = { id: 'l1', address: '4 Rose Lane, Manly', rent_per_week: 800 };

describe('rental applications', () => {
    it('compares open applications and approves one with a message', () => {
        render(
            <Applications
                area="agency"
                listing={listing}
                applications={[
                    row({}),
                    row({ id: 2, details: { name: 'Bob Bright', income_per_week: 2000 }, income_ratio: 2.5, id_verified: false }),
                ]}
                agency
                providers={[]}
            />,
        );
        expect(screen.getByText('Compare applications')).toBeInTheDocument();
        expect(screen.getByText('3.5×')).toBeInTheDocument();
        expect(screen.getByText('Not verified')).toBeInTheDocument();

        fireEvent.click(screen.getAllByRole('button', { name: 'Approve' })[0]);
        fireEvent.change(screen.getByLabelText('Message to Ann Able'), { target: { value: 'See you Friday.' } });
        fireEvent.click(screen.getByLabelText(/Let the other applicants know/));
        fireEvent.click(screen.getByRole('button', { name: 'Approve Ann Able' }));
        expect(post).toHaveBeenCalledWith(
            '/agency/listings/l1/applications/1/approve',
            { preserveScroll: true },
            { message: 'See you Friday.', off_market: true, decline_others: true },
        );
    });

    it('offers the hand-off once approved, with unconnected systems marked as coming soon', () => {
        render(
            <Applications
                area="agency"
                listing={listing}
                applications={[row({ status: 'approved', label: 'Approved' })]}
                agency
                providers={[
                    { key: 'propertyme', name: 'PropertyMe', available: true },
                    { key: 'console', name: 'Console Cloud', available: false },
                ]}
            />,
        );
        fireEvent.click(screen.getByRole('button', { name: 'Send to PropertyMe' }));
        expect(routerPost).toHaveBeenCalledWith('/agency/listings/l1/applications/1/handoff', { provider: 'propertyme' }, { preserveScroll: true });
        expect(screen.getByRole('button', { name: 'Console Cloud: available soon' })).toBeDisabled();
        expect(screen.getByRole('link', { name: 'Download the tenancy summary' })).toHaveAttribute(
            'href',
            '/agency/listings/l1/applications/1/tenancy.csv',
        );
    });
});
