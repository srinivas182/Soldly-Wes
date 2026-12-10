import { act, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const router = vi.hoisted(() => ({ visit: vi.fn(), post: vi.fn() }));
vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return { router, Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a> };
});

import { GlobalSearch } from './global-search';
import { GuidedTour, replayTour } from './guided-tour';
import { NotificationBell } from './notification-bell';

let reply: unknown = {};
beforeEach(() => {
    vi.stubGlobal(
        'fetch',
        vi.fn(async () => ({ ok: true, json: async () => reply }) as Response),
    );
});
afterEach(() => {
    vi.unstubAllGlobals();
    vi.useRealTimers();
});

describe('search from anywhere', () => {
    it('opens with Ctrl+K, shows grouped results and opens one with the keyboard', async () => {
        reply = {
            groups: [
                { group: 'Listings', items: [{ label: '12 Smith Street, Manly', detail: 'For sale', href: '/agent/offers/abc' }] },
                { group: 'Conversations', items: [{ label: 'Bella Buyer', detail: '12 Smith Street', href: '/agent/inbox/4' }] },
            ],
        };
        render(<GlobalSearch area="agent" />);
        fireEvent.keyDown(window, { key: 'k', ctrlKey: true });
        const input = await screen.findByRole('combobox', { name: 'Search' });
        fireEvent.change(input, { target: { value: 'smith' } });
        expect(await screen.findByRole('option', { name: /Bella Buyer/ }, { timeout: 2000 })).toBeInTheDocument();
        expect(screen.getByRole('group', { name: 'Listings' })).toBeInTheDocument();
        expect(vi.mocked(fetch).mock.calls[0][0]).toBe('/search?area=agent&q=smith');

        fireEvent.keyDown(input, { key: 'ArrowDown' });
        expect(screen.getByRole('option', { name: /Bella Buyer/ })).toHaveAttribute('aria-selected', 'true');
        fireEvent.keyDown(input, { key: 'Enter' });
        expect(router.visit).toHaveBeenCalledWith('/agent/inbox/4');
    });
});

describe('notification bell', () => {
    it('shows the unread count and the latest notifications', async () => {
        reply = {
            unread: 2,
            items: [
                {
                    id: 'a1',
                    title: 'New offer on 12 Smith Street',
                    body: 'Bella offered $900,000.',
                    url: '/agent/offers/abc',
                    read: false,
                    at: new Date().toISOString(),
                },
            ],
        };
        render(<NotificationBell unread={2} />);
        const bell = screen.getByRole('button', { name: 'Notifications, 2 unread' });
        fireEvent.pointerDown(bell, { button: 0, pointerType: 'mouse' });
        expect(await screen.findByText('New offer on 12 Smith Street')).toBeInTheDocument();
        expect(screen.getByText('New offer on 12 Smith Street').closest('a')).toHaveAttribute('href', '/notifications/a1');
        expect(screen.getByRole('link', { name: 'See all notifications' })).toHaveAttribute('href', '/notifications');
    });
});

describe('guided tour', () => {
    it('starts once on the home page, moves through the steps and remembers it was seen', () => {
        vi.useFakeTimers();
        render(
            <>
                <main data-tour="page">My day</main>
                <GuidedTour tour="buyer" seen={false} autoStart />
            </>,
        );
        act(() => vi.advanceTimersByTime(700));
        expect(screen.getByRole('dialog', { name: 'Your home search' })).toBeInTheDocument();
        expect(screen.getByText('Step 1 of 3')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Next' }));
        expect(screen.getByRole('dialog', { name: 'Alerts, saved homes and offers' })).toBeInTheDocument();
        fireEvent.keyDown(window, { key: 'Escape' });
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
        expect(router.post).toHaveBeenCalledWith('/tours/buyer/seen', {}, expect.anything());
    });

    it('does not start again once seen, but can be replayed', () => {
        vi.useFakeTimers();
        render(<GuidedTour tour="agent" seen autoStart />);
        act(() => vi.advanceTimersByTime(700));
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
        act(() => replayTour());
        expect(screen.getByRole('dialog', { name: 'This is My day' })).toBeInTheDocument();
    });
});
