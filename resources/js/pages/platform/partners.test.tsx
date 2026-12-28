import { render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: { brand: { name: 'SoldSolo' } } }),
    useForm: (data: Record<string, unknown>) => ({ data, errors: {}, processing: false, setData: vi.fn(), post: vi.fn() }),
}));
vi.mock('@/layouts/platform-layout', () => ({ default: ({ children }: { children: ReactNode }) => <div>{children}</div> }));
vi.mock('@/components/soldly/turnstile', () => ({ Turnstile: () => null }));

import Partners from './partners';

const base = { enabled: true, rate: 20, agencyRate: 20, agentRate: 20, termMonths: null, holdDays: 30, minPayoutCents: 5000, signedIn: false };

describe('Partners page wording (Sprint 64.1)', () => {
    it('uses the agreed wording, with the rate, hold and minimum from the programme settings', () => {
        render(<Partners {...base} />);
        expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent('Refer an agency. Earn 20% of every monthly fee.');
        expect(screen.getByText(/Share your referral link with agencies in your network/)).toHaveTextContent(
            'for as long as they remain a paying customer',
        );
        expect(screen.getByRole('heading', { name: '1. Join free and get your link' })).toBeInTheDocument();
        expect(screen.getByRole('heading', { name: '2. Share it and track every referral' })).toBeInTheDocument();
        expect(screen.getByText(/Payments are held for 30 days to allow for refunds, then paid once your balance reaches \$50/)).toBeInTheDocument();
        expect(screen.getByRole('heading', { name: 'Already on socialrealestate.ai?' })).toBeInTheDocument();
        expect(screen.getByText(/You.re a partner too. Agencies and agents both earn 20%/)).toBeInTheDocument();
        expect(screen.getByText(/can publish their listings automatically to/)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Partner Terms' })).toHaveAttribute('href', '/partner-terms');
        expect(screen.getByText(/I must provide my ABN before my first payout/)).toBeInTheDocument();
    });

    it('stays true when HQ sets different rates or a fixed term', () => {
        render(<Partners {...base} rate={15} agentRate={10} termMonths={12} holdDays={14} minPayoutCents={10000} />);
        expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent('Earn 15% of every monthly fee');
        expect(screen.getByText(/Share your referral link/)).toHaveTextContent('for 12 months');
        expect(screen.getByText(/Agencies earn 20% and agents earn 10%/)).toBeInTheDocument();
        expect(screen.getByText(/held for 14 days/)).toBeInTheDocument();
    });
});
