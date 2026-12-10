import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({ router: { post: vi.fn() } }));

import { lotSummary, LotTable, type LotRow } from './project-stock';

const lot = (id: number, status: string, bedrooms: number): LotRow => ({
    id,
    lot_number: String(100 + id),
    stage: 'Stage 1',
    bedrooms,
    bathrooms: 1,
    car_spaces: 1,
    internal_m2: 80,
    external_m2: null,
    land_m2: null,
    level: '3',
    aspect: 'North',
    price_cents: 90000000,
    status,
    status_label: status === 'available' ? 'Available' : 'On hold',
    held_until: null,
    mine: status === 'held',
    held_by: null,
});

describe('Project stock', () => {
    it('describes a lot plainly', () => {
        expect(lotSummary(lot(1, 'available', 2))).toBe('2 bed · 1 bath · 1 car · 80 m² inside · level 3 · North');
    });

    it('filters lots by status and bedrooms, and marks your own hold', () => {
        render(
            <LotTable
                lots={[lot(1, 'available', 2), lot(2, 'held', 3), lot(3, 'available', 1)]}
                actions={(l) => <button type="button">Act {l.lot_number}</button>}
            />,
        );
        expect(screen.getByText('3 shown')).toBeInTheDocument();
        expect(screen.getByText('On hold (you)')).toBeInTheDocument();
        fireEvent.change(screen.getByLabelText('Show'), { target: { value: 'available' } });
        expect(screen.getByText('2 shown')).toBeInTheDocument();
        fireEvent.change(screen.getByLabelText('Bedrooms'), { target: { value: '2' } });
        expect(screen.getByText('1 shown')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Act 101' })).toBeInTheDocument();
    });
});
