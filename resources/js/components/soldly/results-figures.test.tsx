import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { type ResultsFigures, ResultsFiguresGrid, ReviewList } from './results-figures';

const base: ResultsFigures = {
    ready: true,
    needed: 5,
    count: 12,
    from: '2026-03-01',
    to: '2027-02-01',
    median_days: 34,
    days_count: 12,
    price_vs_guide: 101.5,
    guide_count: 11,
    on_time: 83,
    on_time_count: 12,
    expected_days: 60,
    saved_total_cents: 30000000,
    saved_median_cents: 2400000,
    saved_count: 12,
    rating: 4.6,
    reviews: 9,
    commission_rate: 0.022,
};

describe('results', () => {
    it('shows nothing but the count until there are enough sales', () => {
        render(<ResultsFiguresGrid results={{ ...base, ready: false, count: 3 }} isPrivate />);
        expect(screen.getByText('Results are published once there are 5 sales recorded with us. So far: 3.')).toBeInTheDocument();
    });

    it('says what each figure is based on, and only shows savings for private sales', () => {
        const { rerender } = render(<ResultsFiguresGrid results={base} isPrivate />);
        expect(screen.getByText('34 days')).toBeInTheDocument();
        expect(screen.getByText('From 11 sales')).toBeInTheDocument();
        expect(screen.getByText('Typical saving against 2.2% commission plus marketing')).toBeInTheDocument();
        rerender(<ResultsFiguresGrid results={base} isPrivate={false} />);
        expect(screen.queryByText(/Typical saving/)).toBeNull();
    });

    it('marks reviews as verified and shows replies', () => {
        render(
            <ReviewList
                replyName="Northbank Realty"
                reviews={[
                    {
                        id: 1,
                        rating: 2,
                        text: 'Slow to call back.',
                        name: 'Vera V.',
                        role: 'Seller',
                        suburb: 'Manly',
                        at: null,
                        reply: 'Thanks Vera.',
                        replied_at: null,
                        verified: true,
                    },
                ]}
            />,
        );
        expect(screen.getByRole('img', { name: '2 out of 5 stars' })).toBeInTheDocument();
        expect(screen.getByText('Verified sale')).toBeInTheDocument();
        expect(screen.getByText('Reply from Northbank Realty')).toBeInTheDocument();
    });
});
