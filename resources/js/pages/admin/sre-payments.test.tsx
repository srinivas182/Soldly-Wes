import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
const put = vi.fn();
vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@inertiajs/react', () => ({
    router: { post: (...a: unknown[]) => post(...a), put: (...a: unknown[]) => put(...a) },
    usePage: () => ({ props: { flash: { status: null }, errors: {}, auth: { isSuperAdmin: true } } }),
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
}));

import SrePayments from './sre-payments';

describe('SRE payments (Sprint 48.1)', () => {
    it('starts SRE’s Stripe setup and keeps the switch off until the account is ready', () => {
        render(<SrePayments stripe={{ account: null, ready: false, on: false, details_submitted: false }} payments={[]} />);
        expect(screen.getByLabelText('Pay SRE through Stripe')).toBeDisabled();
        fireEvent.click(screen.getByRole('button', { name: 'Set up SRE’s Stripe account' }));
        expect(post).toHaveBeenCalledWith('/admin/sre-payments/onboarding');
        expect(screen.getByText('No payments to SRE through Stripe yet.')).toBeInTheDocument();
    });

    it('switches on once ready and lists payments', () => {
        render(
            <SrePayments
                stripe={{ account: 'acct_sre', ready: true, on: false, details_submitted: true }}
                payments={[
                    {
                        id: 1,
                        kind: 'package_part',
                        status: 'paid',
                        amount_cents: 19900,
                        payer: 'user',
                        listing: '10 Bay St',
                        package: null,
                        error: null,
                        date: '16 Dec 2026, 9:00am',
                    },
                ]}
            />,
        );
        fireEvent.click(screen.getByLabelText('Pay SRE through Stripe'));
        expect(put).toHaveBeenCalledWith('/admin/sre-payments/switch', { on: true }, expect.anything());
        expect(screen.getByText('SRE part of a seller package')).toBeInTheDocument();
        expect(screen.getByText(/Paid$/)).toBeInTheDocument();
    });
});
