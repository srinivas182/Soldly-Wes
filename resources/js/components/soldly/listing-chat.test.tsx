import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ListingChat } from './listing-chat';

afterEach(() => {
    cleanup(); // unmount first, so no chat refresh runs against the real fetch
    vi.unstubAllGlobals();
    window.localStorage.clear();
});

describe('ListingChat', () => {
    it('starts a chat, shows the AI answer and remembers the chat', async () => {
        const fetchMock = vi.fn().mockResolvedValue({
            ok: true,
            json: async () => ({
                token: 'abc',
                messages: [
                    { id: 1, from: 'You', body: 'Parking?', at: '' },
                    { id: 2, from: 'AI assistant', body: 'Two car spaces.', at: '' },
                ],
            }),
        });
        vi.stubGlobal('fetch', fetchMock);
        render(<ListingChat url="/property/12-harbour-st" assistant />);

        fireEvent.click(screen.getByRole('button', { name: /Ask a question/ }));
        expect(screen.getByText(/An AI assistant answers from the listing details/)).toBeInTheDocument();
        fireEvent.change(screen.getByLabelText('Your name'), { target: { value: 'Bea' } });
        fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'bea@buyer.test' } });
        fireEvent.change(screen.getByLabelText('Your question'), { target: { value: 'Parking?' } });
        fireEvent.click(screen.getByRole('button', { name: /Send/ }));

        await waitFor(() => expect(screen.getByText('Two car spaces.')).toBeInTheDocument());
        expect(fetchMock).toHaveBeenCalledWith('/property/12-harbour-st/assistant', expect.objectContaining({ method: 'POST' }));
        expect(JSON.parse(fetchMock.mock.calls[0][1].body)).toMatchObject({ name: 'Bea', email: 'bea@buyer.test', message: 'Parking?' });
        expect(window.localStorage.getItem('soldly-chat:/property/12-harbour-st')).toBe('abc');
        expect(screen.queryByLabelText('Your name')).not.toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Delete this chat' })).toBeInTheDocument();
        await waitFor(() =>
            expect(fetchMock).toHaveBeenCalledWith('/property/12-harbour-st/assistant/abc', expect.objectContaining({ method: 'GET' })),
        );
    });

    it('shows the first validation error', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false, json: async () => ({ errors: { email: ['Enter a valid email.'] } }) }));
        render(<ListingChat url="/property/x" assistant={false} />);
        fireEvent.click(screen.getByRole('button', { name: /Ask a question/ }));
        expect(screen.getByText('The seller or agent replies here and by email.')).toBeInTheDocument();
        fireEvent.change(screen.getByLabelText('Your question'), { target: { value: 'Hi' } });
        fireEvent.click(screen.getByRole('button', { name: /Send/ }));
        expect(await screen.findByRole('alert')).toHaveTextContent('Enter a valid email.');
    });
});
