import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return { Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a> };
});

import { CoachTip, resetCoachCache } from './coach-tip';

let calls: { url: string; init?: RequestInit }[] = [];
let reply: Record<string, unknown> = {};

beforeEach(() => {
    calls = [];
    resetCoachCache();
    vi.stubGlobal(
        'fetch',
        vi.fn(async (url: string, init?: RequestInit) => {
            calls.push({ url, init });
            return { ok: true, json: async () => reply } as Response;
        }),
    );
});

afterEach(() => vi.unstubAllGlobals());

describe('CoachTip', () => {
    it('shows the tip as a pop-up and marks it seen when closed', async () => {
        reply = { tip: { id: 5, text: 'Call one past vendor today.' }, show: 'modal' };
        render(<CoachTip area="agent" />);
        expect(await screen.findByRole('dialog')).toHaveTextContent('Call one past vendor today.');
        fireEvent.click(screen.getByRole('button', { name: "Thanks, let's go" }));
        await waitFor(() => expect(calls.some((c) => c.url === '/agent/coach/seen')).toBe(true));
        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('can switch to a card from the pop-up', async () => {
        reply = { tip: { id: 6, text: 'Book your next appraisal.' }, show: 'modal' };
        render(<CoachTip area="agency" />);
        fireEvent.click(await screen.findByRole('button', { name: 'Show as a card instead' }));
        await waitFor(() => expect(calls.find((c) => c.url === '/agency/coach/seen')?.init?.body).toContain('"show":"card"'));
    });

    it('waits as a card while the guided tour runs, and shows nothing without a tip', async () => {
        reply = { tip: { id: 7, text: 'Plan tomorrow tonight.' }, show: 'modal' };
        const { unmount } = render(<CoachTip area="agent" tourPending />);
        expect(await screen.findByRole('complementary', { name: 'Tip of the day' })).toHaveTextContent('Plan tomorrow tonight.');
        expect(screen.queryByRole('dialog')).toBeNull();
        unmount();

        resetCoachCache();
        reply = { tip: null };
        const { container } = render(<CoachTip area="agent" />);
        await waitFor(() => expect(calls.length).toBe(2));
        expect(container).toBeEmptyDOMElement();
    });
});
