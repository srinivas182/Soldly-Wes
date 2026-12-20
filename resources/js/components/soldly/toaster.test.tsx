import { act, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { dismissToast, failureText, firstError, flashText, shownOnPage, toast, Toaster, toastFlash } from './toaster';

describe('Toaster (QA round 4)', () => {
    afterEach(() => {
        vi.useRealTimers();
        for (let i = 0; i < 100; i++) dismissToast(i);
    });

    it('shows success, warning and error toasts, announces errors at once and lets people close them', () => {
        vi.useFakeTimers();
        render(<Toaster />);
        act(() => {
            toast('success', 'Saved.');
            toast('warning', 'Your trial ends in 3 days.');
            toast('error', 'That promo code has expired.');
            toast('error', 'That promo code has expired.');
        });
        expect(screen.getByRole('alert')).toHaveTextContent('Problem: That promo code has expired.');
        expect(screen.getAllByRole('status').map((s) => s.textContent)).toEqual(['Done: Saved.', 'Warning: Your trial ends in 3 days.']);
        fireEvent.click(screen.getAllByRole('button', { name: 'Close this message' })[0]);
        expect(screen.queryByText('Saved.')).not.toBeInTheDocument();
        act(() => vi.advanceTimersByTime(8000));
        expect(screen.queryByRole('alert')).not.toBeInTheDocument();
    });

    it('turns flash messages into toasts, skipping codes and messages the page already shows', () => {
        vi.useFakeTimers();
        render(
            <>
                <p role="status">Office added.</p>
                <Toaster />
            </>,
        );
        act(() => {
            toastFlash({ status: 'Office added.', error: 'Could not reach the CRM.' });
            toastFlash({ status: 'verification-link-expired' });
            vi.advanceTimersByTime(100);
        });
        expect(screen.getByRole('alert')).toHaveTextContent('Could not reach the CRM.');
        expect(screen.getAllByText('Office added.')).toHaveLength(1);
        expect(flashText('verification-link-sent')).toBe('A new confirmation link is on its way. Check your email.');
        expect(flashText('verification-link-expired')).toBeNull();
        expect(shownOnPage('Office added.')).toBe(true);
    });

    it('words form errors and failed requests', () => {
        expect(firstError({ promo: 'That promo code has expired.', other: 'x' })).toBe('That promo code has expired.');
        expect(firstError({})).toBeNull();
        expect(failureText(403)).toBe("You don't have permission to do that.");
        expect(failureText(500)).toBe('Something went wrong. Please try again.');
    });
});
