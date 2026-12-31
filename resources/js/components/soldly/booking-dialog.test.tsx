import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({ router: { post: (...args: unknown[]) => post(...args) } }));

import { BookingLink, bookingToken } from './booking-dialog';

const token = 'FiQHRJcPWSRDxuDOfClDbeEdVKIuRuyNiWtzGo6a';

describe('BookingLink (Sprint 71.8, Akshay 31 Dec)', () => {
    it('opens the booking in a pop-up with add to calendar and cancel, instead of a separate page', () => {
        render(
            <BookingLink
                url={`/inspection-bookings/${token}`}
                title="15 Coral Street, Seaview Downs SA 5049, Friday 1 January, 11:30am"
                detail="Booked"
            >
                Details
            </BookingLink>,
        );
        fireEvent.click(screen.getByRole('link', { name: 'Details' }));
        expect(screen.getByRole('dialog', { name: 'Your inspection' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Add to calendar' })).toHaveAttribute('href', `/inspection-bookings/${token}.ics`);

        fireEvent.click(screen.getByRole('button', { name: 'Cancel my booking' }));
        fireEvent.click(screen.getByRole('button', { name: 'Yes, cancel my booking' }));
        expect(post).toHaveBeenCalledWith(`/inspection-bookings/${token}/cancel`, {}, expect.objectContaining({ preserveScroll: true }));
    });

    it('leaves other links alone', () => {
        expect(bookingToken('/buyer/offers')).toBeNull();
        render(
            <BookingLink url="/buyer/offers" title="Offer">
                Your offer
            </BookingLink>,
        );
        expect(screen.getByRole('link', { name: 'Your offer' })).toHaveAttribute('href', '/buyer/offers');
    });
});
