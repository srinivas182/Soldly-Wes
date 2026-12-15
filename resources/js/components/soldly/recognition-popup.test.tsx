import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { RecognitionPopup, resetRecognitionCache } from './recognition-popup';

let calls: string[] = [];
let reply: Record<string, unknown> = {};

beforeEach(() => {
    calls = [];
    resetRecognitionCache();
    vi.stubGlobal(
        'fetch',
        vi.fn(async (url: string) => {
            calls.push(url);
            return { ok: true, json: async () => reply } as Response;
        }),
    );
});

afterEach(() => vi.unstubAllGlobals());

describe('RecognitionPopup', () => {
    it('shows the note, the numbers and who it is from, then marks it seen', async () => {
        reply = {
            recognition: {
                id: 3,
                kind: 'agent',
                period: '1–15 Dec 2026',
                text: 'Well done, Sam.',
                note: 'Great auction.',
                from: 'Pat Principal',
                stats: [{ label: 'Homes sold', value: 2 }],
            },
        };
        const shown = vi.fn();
        render(<RecognitionPopup area="agent" onShown={shown} />);
        const dialog = await screen.findByRole('dialog');
        expect(dialog).toHaveTextContent('Well done, Sam.');
        expect(dialog).toHaveTextContent('Great auction.');
        expect(dialog).toHaveTextContent('From Pat Principal');
        expect(dialog).toHaveTextContent('Homes sold2');
        expect(shown).toHaveBeenCalled();
        fireEvent.click(screen.getByRole('button', { name: 'Thank you' }));
        await waitFor(() => expect(calls).toContain('/agent/recognition/3/seen'));
        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('shows nothing when there is nothing new', async () => {
        reply = { recognition: null };
        const { container } = render(<RecognitionPopup area="agency" />);
        await waitFor(() => expect(calls).toEqual(['/agency/recognition/latest']));
        expect(container).toBeEmptyDOMElement();
    });
});
