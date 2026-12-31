import { act, fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: { flash: {}, auth: { user: null }, demo: null } }),
    useForm: (initial: Record<string, unknown>) => ({
        data: initial,
        setData: vi.fn(),
        post: vi.fn(),
        processing: false,
        errors: {},
        reset: vi.fn(),
    }),
}));

import { bookInspection, InspectionBooking } from './inspection-booking';

describe('InspectionBooking (Sprint 71.9, Parul set 3)', () => {
    it('opens the booking form when "Book a place" is pressed elsewhere on the page', () => {
        Element.prototype.scrollIntoView = vi.fn();
        render(
            <InspectionBooking
                url="/property/x"
                inspections={[
                    {
                        id: 7,
                        label: 'Fri 1 Jan, 11:00-11:30am',
                        starts_at: '2027-01-01T00:00:00Z',
                        ends_at: '2027-01-01T00:30:00Z',
                        places_left: null,
                        registration_required: false,
                        running_late: null,
                        private: false,
                    },
                ]}
            />,
        );
        expect(screen.getByRole('button', { name: 'Book a place' })).toHaveAttribute('aria-expanded', 'false');
        act(() => bookInspection());
        expect(screen.getByRole('button', { name: 'Book a place' })).toHaveAttribute('aria-expanded', 'true');
        expect(screen.getByLabelText(/Your name/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Book a place' }));
    });
});
