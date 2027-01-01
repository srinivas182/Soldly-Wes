import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({ router: { post: (...a: unknown[]) => post(...a), reload: vi.fn() } }));

import { SreDialog, type SreState } from './sre-dialog';

const base: SreState = {
    status: null,
    problem: null,
    link: null,
    ends: null,
    sent_photos: null,
    photos: 3,
    max: 60,
    agreement: 'Send my Property Card, with photos and prices, to Social Real Estate. I open it there with my own sign-in.',
};

describe('Keep my card on SRE too (Sprint 72.9)', () => {
    it('says what is not sent and needs the yes', () => {
        render(<SreDialog open onClose={() => {}} base="/c" sre={base} />);
        expect(screen.getByText('Receipts')).toBeInTheDocument();
        expect(screen.getByText('Photos of labels')).toBeInTheDocument();
        const button = screen.getByRole('button', { name: 'Send my card' });
        expect(button).toBeDisabled();
        fireEvent.click(screen.getByLabelText(base.agreement));
        fireEvent.click(button);
        expect(post).toHaveBeenCalledWith('/c/sre', { agree: true }, expect.anything());
    });

    it('shows the link only once sent, and a kind message when SRE is closed', () => {
        const { rerender } = render(<SreDialog open onClose={() => {}} base="/c" sre={{ ...base, status: 'sending' }} />);
        expect(screen.getByRole('status')).toHaveTextContent('The link shows here when the last photo is in.');
        expect(screen.queryByRole('link')).not.toBeInTheDocument();
        rerender(<SreDialog open onClose={() => {}} base="/c" sre={{ ...base, status: 'failed', problem: 'closed' }} />);
        expect(screen.getByRole('alert')).toHaveTextContent("Social Real Estate isn't taking cards right now. Your card here is safe.");
        rerender(
            <SreDialog
                open
                onClose={() => {}}
                base="/c"
                sre={{ ...base, status: 'sent', link: 'https://sre.test/x', ends: '31 January 2027', sent_photos: 3 }}
            />,
        );
        expect(screen.getByRole('link', { name: 'Open it on Social Real Estate' })).toHaveAttribute('href', 'https://sre.test/x');
    });
});
