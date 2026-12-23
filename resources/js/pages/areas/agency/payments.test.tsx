import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
    router: { post: vi.fn() },
    usePage: () => ({
        url: '/agency/payments',
        props: { auth: { user: { name: 'Jess', email: 'j@example.com' } }, areas: [], errors: {}, flash: {} },
    }),
}));

import Payments from './payments';

const account = { status: 'active', label: 'Connected', charges_enabled: true, payouts_enabled: true, requirements: [], connected_at: null };

describe('Agency payments (Sprint 58.4)', () => {
    it('explains where the money goes, with links to each place', () => {
        render(<Payments account={account} returned={null} />);
        expect(screen.getByRole('link', { name: 'Packages and pricing' })).toHaveAttribute('href', '/agency/packages');
        expect(screen.getByRole('link', { name: 'Set up pay at settlement' })).toHaveAttribute('href', '/agency/payments/pay-later');
        expect(screen.getByRole('link', { name: 'Billing' })).toHaveAttribute('href', '/agency/billing');
        expect(screen.getByText(/No success fees yet/)).toBeInTheDocument();
    });
});
