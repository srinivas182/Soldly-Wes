import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const patch = vi.fn();
vi.mock('@inertiajs/react', () => ({ router: { patch: (...a: unknown[]) => patch(...a), reload: vi.fn() } }));

import { AttendeeNotes } from './attendee-notes';

const props = {
    url: '/agent/inspection-attendances/5',
    name: 'Srini',
    notes: '15 Dec 2:10pm Wes: loved the backyard',
    interest: null,
    tags: ['backyard'],
    tagOptions: { price: 'Price', backyard: 'Backyard' },
    interestOptions: { hot: 'Hot', warm: 'Warm', cold: 'Cold' },
};

describe('AttendeeNotes', () => {
    it('shows the notes, toggles tags and adds a typed note', () => {
        render(<AttendeeNotes {...props} voice={false} />);
        expect(screen.getByText(/loved the backyard/)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Backyard' })).toHaveAttribute('aria-pressed', 'true');
        fireEvent.click(screen.getByRole('button', { name: 'Price' }));
        expect(patch).toHaveBeenLastCalledWith(
            '/agent/inspection-attendances/5',
            expect.objectContaining({ tags: ['backyard', 'price'] }),
            expect.anything(),
        );
        fireEvent.change(screen.getByLabelText('Note about Srini'), { target: { value: 'Needs finance first' } });
        fireEvent.click(screen.getByRole('button', { name: 'Add' }));
        expect(patch).toHaveBeenLastCalledWith(
            '/agent/inspection-attendances/5',
            expect.objectContaining({ notes: '15 Dec 2:10pm Wes: loved the backyard\nNeeds finance first' }),
            expect.anything(),
        );
        expect(screen.queryByRole('button', { name: /Voice note/ })).toBeNull();
    });

    it('offers a voice note when it is switched on', () => {
        render(<AttendeeNotes {...props} voice />);
        expect(screen.getByRole('button', { name: 'Voice note about Srini' })).toBeInTheDocument();
    });
});
