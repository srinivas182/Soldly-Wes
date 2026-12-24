import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const get = vi.fn();
const put = vi.fn();
vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@inertiajs/react', () => ({
    router: { get: (...a: unknown[]) => get(...a), put: (...a: unknown[]) => put(...a) },
    usePage: () => ({ props: { flash: { status: null } } }),
}));

import BuyerLeads, { type BuyerLeadRow, filtersSet } from './buyer-leads';

const row: BuyerLeadRow = {
    id: 1,
    name: 'Ana Buyer',
    email: 'ana@buyer.test',
    phone: '0412 111 222',
    listing: { id: 'l1', address: '12 Harbour St, Manly' },
    agent: 'Wes Agent',
    source: 'Open inspection attendee',
    stage: 'attended',
    score: 55,
    band: 'warm',
    reasons: [{ key: 'wants_contract', label: 'Asked for the contract', points: 15 }],
    visits: 1,
    enquiries: 2,
    tags: [],
    received_at: '2026-12-15T10:00:00Z',
    answered: false,
    next: 'Send the contract',
};

const props = {
    filters: {},
    results: { rows: [row], total: 1, page: 1, pages: 1 },
    listings: [{ id: 'l1', address: '12 Harbour St, Manly' }],
    agents: [{ id: 7, name: 'Wes Agent' }],
    sources: { open_inspection: 'Open inspection', booked: 'Booked, not yet come' },
    tags: { pre_approved: 'Pre-approved finance' },
    chosen: { id: 'l1', address: '12 Harbour St, Manly', agency: true, seller_names: false },
};

describe('Buyer leads (Sprint 47.4)', () => {
    it('offers Clear only once something is filtered (Sprint 61.1)', () => {
        expect(filtersSet({ sort: 'score' })).toBe(false);
        expect(filtersSet({ sort: 'score', view: 'board', page: '2' })).toBe(false);
        expect(filtersSet({ sort: 'score', q: 'kim' })).toBe(true);
        expect(filtersSet({ sort: 'newest' })).toBe(true);
    });

    it('shows each buyer with the score, reasons and next step, and filters', () => {
        render(<BuyerLeads area="agency" {...props} />);
        expect(screen.getByText('Ana Buyer')).toBeInTheDocument();
        expect(screen.getByText('55/100')).toBeInTheDocument();
        expect(screen.getByText('Asked for the contract (+15)')).toBeInTheDocument();
        expect(screen.getByText('Send the contract')).toBeInTheDocument();
        expect(screen.getByText('Not answered yet')).toBeInTheDocument();
        fireEvent.change(screen.getByLabelText('Search name, email or mobile'), { target: { value: 'ana' } });
        fireEvent.change(screen.getByLabelText('How keen'), { target: { value: 'hot' } });
        fireEvent.change(screen.getByLabelText('Agent'), { target: { value: '7' } });
        fireEvent.click(screen.getByRole('button', { name: 'Show buyers' }));
        expect(get).toHaveBeenCalledWith('/agency/buyer-leads', { sort: 'score', q: 'ana', band: 'hot', agent: '7' }, expect.anything());
    });

    it('offers the vendor PDF, the team CSV and the seller name switch for a chosen home', () => {
        render(<BuyerLeads area="agency" {...props} />);
        expect(screen.getByRole('link', { name: /Vendor report/ })).toHaveAttribute('href', '/agency/buyer-leads/listings/l1/report.pdf');
        expect(screen.getByRole('link', { name: /All buyers/ })).toHaveAttribute('href', '/agency/buyer-leads/listings/l1/buyers.csv');
        fireEvent.click(screen.getByLabelText(/The seller sees buyers’ names/));
        expect(put).toHaveBeenCalledWith('/agency/buyer-leads/listings/l1/seller-names', { show: true }, expect.anything());
    });

    it('gives private sellers the PDF only, with no agent column', () => {
        render(<BuyerLeads area="seller" {...props} agents={[]} chosen={{ ...props.chosen, agency: false }} />);
        expect(screen.queryByRole('link', { name: /All buyers/ })).not.toBeInTheDocument();
        expect(screen.queryByLabelText(/The seller sees buyers’ names/)).not.toBeInTheDocument();
        expect(screen.queryByText(/Wes Agent/)).not.toBeInTheDocument();
    });
});
