import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import AdminCells, { type CellsProps } from './cells';

vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));

const props: CellsProps = {
    cells: [
        {
            id: '1',
            name: 'Cell 1',
            status: 'active',
            wave: 1,
            this_cell: true,
            reachable: true,
            agencies: 120,
            people: 900,
            site_addresses: 130,
            listings_indexed: 2400,
            release: { tag: 'c4f5549', status: 'rolled_back', note: 'failed the health gate after 5 minutes', at: '2026-12-19T10:00:00Z' },
            figures_day: '2026-12-15',
            figures: { mrr_cents: 1234500 },
        },
        {
            id: '2',
            name: 'Cell 2',
            status: 'active',
            wave: 2,
            this_cell: false,
            reachable: false,
            agencies: 3,
            people: 10,
            site_addresses: 3,
            listings_indexed: 0,
            release: null,
            figures_day: null,
            figures: {},
        },
    ],
    totals: { mrr_cents: 1234500, paying_agencies: 100, agencies: 123, agents: 800, live_listings: 2400 },
    switches: { router: false, global_index: false, agency_lock: 'observe', shared_key: true },
};

describe('Admin → Cells', () => {
    it('shows every cell, the platform totals and the switches in plain words', () => {
        render(<AdminCells {...props} />);
        expect(screen.getByText(/this one/)).toBeInTheDocument();
        expect(screen.getByText('No private address set')).toBeInTheDocument();
        expect(screen.getByText('Not counted yet')).toBeInTheDocument();
        expect(screen.getAllByText('$12,345').length).toBeGreaterThan(0);
        expect(screen.getByText('Database lock per agency (observe)')).toBeInTheDocument();
    });

    it('shows each cell’s release and how its wave went (49.6)', () => {
        render(<AdminCells {...props} />);
        expect(screen.getByText('c4f5549')).toBeInTheDocument();
        expect(screen.getByText('Rolled back')).toBeInTheDocument();
        expect(screen.getByText('failed the health gate after 5 minutes')).toBeInTheDocument();
        expect(screen.getByText('Not recorded yet')).toBeInTheDocument();
    });
});
