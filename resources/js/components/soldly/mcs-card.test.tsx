import { act, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const card = {
    id: 3,
    headline: 'Got a business idea?',
    body: 'We build apps for any industry.',
    cta: 'Book a free call',
    promise: 'Free first call.',
    website: 'https://www.mayuraconsultancy.com',
    logo: null,
    logo_dark: null,
};

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: { auth: { user: { name: 'Wes' }, mcsCard: card } } }),
}));

import { McsCardSlot } from './mcs-card';

describe('MCS card', () => {
    const fetchMock = vi.fn(() => Promise.resolve({ ok: true, json: () => Promise.resolve({ ok: true, url: 'https://calendly.com/mcs' }) }));

    beforeEach(() => {
        vi.useFakeTimers();
        fetchMock.mockClear();
        vi.stubGlobal('fetch', fetchMock);
    });
    afterEach(() => vi.useRealTimers());

    it('waits for the first minute and for them to be idle, never blocks, and records that it was shown', () => {
        window.sessionStorage.clear();
        render(<McsCardSlot area="agency" />);
        act(() => vi.advanceTimersByTime(30_000));
        expect(screen.queryByText('Got a business idea?')).not.toBeInTheDocument();
        act(() => vi.advanceTimersByTime(60_000));
        expect(screen.getByRole('complementary', { name: 'Got a business idea?' })).toBeInTheDocument();
        expect(fetchMock).toHaveBeenCalledWith(
            '/agency/mcs/events',
            expect.objectContaining({ body: JSON.stringify({ event: 'shown', card_id: 3, profile_id: null }) }),
        );
    });

    it('closes with Esc as "Not now", and "Don’t show me MCS again" is there', () => {
        window.sessionStorage.clear();
        render(<McsCardSlot area="agent" />);
        act(() => vi.advanceTimersByTime(60_000));
        expect(screen.getByRole('button', { name: 'Don’t show me MCS again' })).toBeInTheDocument();
        fireEvent.keyDown(window, { key: 'Escape' });
        expect(screen.queryByText('Got a business idea?')).not.toBeInTheDocument();
        expect(fetchMock).toHaveBeenLastCalledWith(
            '/agent/mcs/events',
            expect.objectContaining({ body: JSON.stringify({ event: 'later', card_id: 3, profile_id: null }) }),
        );
    });
});
