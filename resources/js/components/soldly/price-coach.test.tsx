import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const router = vi.hoisted(() => ({ post: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router }));

import { CoachBadge, type CoachCheck, PriceCoachCard } from './price-coach';

const check: CoachCheck = {
    recommendation: 'review_price',
    label: 'Review your price',
    headline: 'Buyers are telling you something about the price',
    reasons: ['3 of the 4 people who gave feedback said the price seems too high.', 'Only you decide your price.'],
    figures: {
        days_on_market: 24,
        views_week: 180,
        enquiries_week: 1,
        trend: [
            { week: '2 Nov', views: 200, enquiries: 3 },
            { week: '9 Nov', views: 180, enquiries: 1 },
        ],
    },
    benchmark: { area: 'Manly', similar: 5, views_week: 210, enquiries_week: 3.5, median_days_to_sell: 31 },
    checked_at: '2026-12-14T08:00:00Z',
};

describe('price and speed coach', () => {
    it('shows one recommendation, its reasons and how the home compares', () => {
        render(<PriceCoachCard coach={check} area="seller" listingId="abc" />);
        expect(screen.getByRole('region', { name: 'Price and speed coach' })).toHaveTextContent('Review your price');
        expect(screen.getByText('3 of the 4 people who gave feedback said the price seems too high.')).toBeInTheDocument();
        expect(screen.getByText('vs 210')).toBeInTheDocument();
        expect(screen.getByText('31')).toBeInTheDocument();
        expect(screen.getByText(/5 similar homes on SoldSolo in Manly/)).toBeInTheDocument();
        expect(screen.getByText('Week of 9 Nov: 180 views, 1 enquiries')).toBeInTheDocument();
    });

    it('runs a check on request', () => {
        render(<PriceCoachCard coach={null} area="seller" listingId="abc" />);
        fireEvent.click(screen.getByRole('button', { name: 'Run my first check' }));
        expect(router.post).toHaveBeenCalledWith('/seller/listings/abc/coach', {}, expect.anything());
    });

    it('labels the listings table', () => {
        render(<CoachBadge coach={{ recommendation: 'hold', label: 'Hold steady', headline: 'On track' }} />);
        expect(screen.getByText('Hold steady')).toHaveAttribute('title', 'On track');
    });
});
