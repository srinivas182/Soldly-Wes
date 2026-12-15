import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { AiWriter, type AiState } from './ai-writer';

const ai: AiState = { available: true, used: 0, limit: 10, suggestions: [], assisted: {}, tones: { warm: 'Warm' }, changes: {}, voice: true };

afterEach(() => vi.unstubAllGlobals());

describe('Speak or type the listing', () => {
    it('sends the person’s own words, shows both versions and the claims to check', async () => {
        const fetchMock = vi.fn(async () => ({
            ok: true,
            json: async () => ({
                listing: {},
                draft: { headlines: ['Sunny home'], description: 'AI tidy version.', issues: [], to_confirm: ['harbour views'] },
            }),
        }));
        vi.stubGlobal('fetch', fetchMock);
        const onUse = vi.fn();
        render(<AiWriter base="/seller/listings/abc" ai={ai} photos={3} hasDescription={false} disabled={false} onListing={vi.fn()} onUse={onUse} />);

        fireEvent.change(screen.getByLabelText(/in your own words/), { target: { value: 'We love the harbour views.' } });
        fireEvent.click(screen.getByRole('button', { name: /Write it for me/ }));

        await screen.findByText('Check these are true before you use it');
        const body = JSON.parse((fetchMock.mock.calls[0] as unknown as [string, RequestInit])[1].body as string);
        expect(body.own_words).toBe('We love the harbour views.');
        expect(screen.getByText('harbour views')).toBeInTheDocument();
        expect(screen.getByText('Your words')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Use my words' }));
        await waitFor(() => expect(onUse).toHaveBeenCalledWith('description', 'We love the harbour views.'));
    });

    it('offers speaking only when it is switched on', () => {
        const { rerender } = render(
            <AiWriter base="/b" ai={ai} photos={0} hasDescription={false} disabled={false} onListing={vi.fn()} onUse={vi.fn()} />,
        );
        expect(screen.getByRole('button', { name: /Speak instead/ })).toBeInTheDocument();
        rerender(
            <AiWriter
                base="/b"
                ai={{ ...ai, voice: false }}
                photos={0}
                hasDescription={false}
                disabled={false}
                onListing={vi.fn()}
                onUse={vi.fn()}
            />,
        );
        expect(screen.queryByRole('button', { name: /Speak instead/ })).toBeNull();
    });
});
