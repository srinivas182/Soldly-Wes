import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { AiDraft } from './ai-draft';
import type { AiState } from './ai-writer';

const ai: AiState = { available: true, used: 0, limit: 30, suggestions: [], assisted: {}, tones: { warm: 'Warm' }, changes: {}, draft: null };
const drafted: AiState = {
    ...ai,
    used: 1,
    draft: { headlines: ['Bright home with a deck', 'Open-plan living'], filled: ['headline', 'description', 'cover'], to_confirm: ['pool'] },
};

afterEach(() => vi.unstubAllGlobals());

function props(over: Partial<Parameters<typeof AiDraft>[0]> = {}) {
    return {
        base: '/seller/listings/abc',
        ai,
        photos: 3,
        headline: null,
        disabled: false,
        onListing: vi.fn(),
        onHeadline: vi.fn(),
        onSeeWords: vi.fn(),
        ...over,
    };
}

describe('Draft my listing with AI (Sprint 74)', () => {
    it('needs a photo first, and offers writing it yourself', () => {
        const p = props({ photos: 0 });
        render(<AiDraft {...p} />);
        expect(screen.getByRole('button', { name: /Draft my listing with AI/ })).toBeDisabled();
        expect(screen.getByText(/Add at least one photo/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: /write it myself/ }));
        expect(p.onSeeWords).toHaveBeenCalled();
    });

    it('drafts from the photos, showing what it is doing, then hands back the listing and photos', async () => {
        let finish: (v: unknown) => void = () => {};
        const fetchMock = vi.fn(() => new Promise((r) => (finish = r)));
        vi.stubGlobal('fetch', fetchMock);
        const p = props();
        render(<AiDraft {...p} />);

        fireEvent.click(screen.getByRole('button', { name: /Draft my listing with AI/ }));
        expect(await screen.findByText('Looking at your 3 photos…')).toBeInTheDocument();
        expect(screen.getByText('Writing three headlines')).toBeInTheDocument();
        finish({ ok: true, json: async () => ({ listing: { id: 'abc' }, media: [{ id: 1 }], draft: {} }) });

        expect(await screen.findByText('Your listing is drafted. Check it below.')).toBeInTheDocument();
        expect(fetchMock.mock.calls[0]).toEqual(expect.arrayContaining(['/seller/listings/abc/ai/draft']));
        expect(p.onListing).toHaveBeenCalledWith({ id: 'abc' }, [{ id: 1 }]);
    });

    it('lets the seller pick a headline, keep or remove what came from the photos, and ask for a change', async () => {
        const fetchMock = vi.fn(async () => ({ ok: true, json: async () => ({ listing: {} }) }));
        vi.stubGlobal('fetch', fetchMock);
        const p = props({ ai: drafted, headline: 'Bright home with a deck' });
        render(<AiDraft {...p} />);

        expect(screen.getByText('Cover photo')).toBeInTheDocument();
        expect(screen.getByRole('radio', { name: 'Bright home with a deck' })).toBeChecked();
        fireEvent.click(screen.getByRole('radio', { name: 'Open-plan living' }));
        expect(p.onHeadline).toHaveBeenCalledWith('Open-plan living');

        fireEvent.click(screen.getByRole('button', { name: 'Remove: pool' }));
        expect(await screen.findByText('Removed: pool.')).toBeInTheDocument();
        const call = fetchMock.mock.calls[0] as unknown as [string, RequestInit];
        expect(call[0]).toBe('/seller/listings/abc/ai/draft/check');
        expect(JSON.parse(call[1].body as string)).toEqual({ phrase: 'pool', keep: false });

        fireEvent.change(screen.getByLabelText(/Ask in your own words/), { target: { value: 'Mention the new carpet' } });
        fireEvent.click(screen.getByRole('button', { name: /Change it/ }));
        await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(2));
        const change = fetchMock.mock.calls[1] as unknown as [string, RequestInit];
        expect(change[0]).toBe('/seller/listings/abc/ai/draft/change');
        expect(JSON.parse(change[1].body as string)).toEqual({ instruction: 'Mention the new carpet' });
    });

    it('shows the reason when the AI cannot help', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn(async () => ({ ok: false, json: async () => ({ errors: { ai: ['You have used all 30 AI requests for this listing.'] } }) })),
        );
        render(<AiDraft {...props()} />);
        fireEvent.click(screen.getByRole('button', { name: /Draft my listing with AI/ }));
        expect(await screen.findByText(/used all 30 AI requests/)).toBeInTheDocument();
    });
});
