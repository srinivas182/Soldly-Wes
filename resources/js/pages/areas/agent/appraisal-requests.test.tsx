import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
    router: { post: (...a: unknown[]) => post(...a) },
    usePage: () => ({ props: { flash: {} } }),
}));
vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));

import AppraisalRequests from './appraisal-requests';

const base = {
    suburb: 'Manly NSW 2095',
    property_type: 'house',
    timing: 'As soon as possible',
    places_left: 1,
    agency: 'Harbour Realty',
    received: '2026-12-29T00:00:00Z',
    deal_url: null,
};

describe('Paid assisted leads for agents (Sprint 70.1)', () => {
    it('shows the fee before accepting, and accepting is one tap', () => {
        render(
            <AppraisalRequests
                requests={[{ ...base, id: 1, status: 'open', owner: null }]}
                places={1}
                fee="$108.90 including GST"
                feePrice="$108.90"
                toClaim={[]}
            />,
        );
        expect(screen.getByText(/The lead fee is \$108.90 including GST, on your agency's next invoice./)).toBeInTheDocument();
        expect(screen.queryByText(/places left/)).toBeNull();
        const accept = screen.getByRole('button', { name: 'Accept Manly NSW 2095 and pay $108.90 including GST' });
        expect(accept).toHaveTextContent('Accept and pay $108.90');
        fireEvent.click(accept);
        expect(post).toHaveBeenCalledWith('/agent/appraisal-requests/1/accept', {}, { preserveScroll: true });
    });

    it('lets the agent ask for the fee back with how they tried to reach the owner', () => {
        render(
            <AppraisalRequests
                requests={[
                    {
                        ...base,
                        id: 2,
                        status: 'accepted',
                        owner: { name: 'Kate Wilson', email: 'kate@example.com', phone: null, address: '7 Elm Court', message: null },
                        fee_cents: 10890,
                        credit: null,
                        can_ask_for_credit: true,
                    },
                ]}
                places={1}
                fee="$108.90 including GST"
                feePrice="$108.90"
                creditDays={14}
                toClaim={[]}
            />,
        );
        fireEvent.click(screen.getByRole('button', { name: /Ask for the fee back/ }));
        fireEvent.click(screen.getByRole('button', { name: 'Ask for the fee back' }));
        expect(screen.getByText(/Tell us how you tried to reach the owner/)).toBeInTheDocument();
        expect(post).not.toHaveBeenCalledWith('/agent/appraisal-requests/2/credit', expect.anything(), expect.anything());

        fireEvent.change(screen.getByLabelText('How did you try to reach them?'), {
            target: { value: 'Called three times and emailed, no answer.' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Ask for the fee back' }));
        expect(post).toHaveBeenCalledWith(
            '/agent/appraisal-requests/2/credit',
            { reason: 'Called three times and emailed, no answer.' },
            expect.anything(),
        );
    });

    it('keeps the free wording when HQ charges nothing', () => {
        render(<AppraisalRequests requests={[{ ...base, id: 3, status: 'open', places_left: 3, owner: null }]} places={3} toClaim={[]} />);
        expect(screen.getByText(/The first 3 agents to accept/)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Accept Manly NSW 2095' })).toBeInTheDocument();
        expect(screen.getByText(/3 of 3 places left/)).toBeInTheDocument();
    });
});
