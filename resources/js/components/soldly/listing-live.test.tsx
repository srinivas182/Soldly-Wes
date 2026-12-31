import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    router: { post: (...args: unknown[]) => post(...args) },
}));

import { ListingLive, type LiveNoticeData } from './listing-live';

const live: LiveNoticeData = {
    address: '12 Bayview Road, Seaview QLD 4000',
    photo: 'https://soldsolo.test/front.jpg',
    url: 'https://homes.soldsolo.test/12-bayview-road',
    live_since: '2026-12-31T10:00:00Z',
    portals: [
        { name: 'socialrealestate.ai', status: 'live', label: 'Live', ad_url: 'https://socialrealestate.ai/l/1' },
        { name: 'realestate.com.au', status: 'queued', label: 'Sending', ad_url: null },
    ],
    open_home_url: '/seller/inspections',
    sign_url: '/seller/listings/l1/edit#marketing',
};

describe('ListingLive (Sprint 71.4)', () => {
    afterEach(() => vi.restoreAllMocks());

    it('says it is live, where, and the next three things to do', () => {
        render(<ListingLive id="l1" live={live} />);
        expect(screen.getByRole('heading', { name: 'Your listing is live' })).toBeInTheDocument();
        expect(screen.getByRole('img', { name: 'Front photo of 12 Bayview Road, Seaview QLD 4000' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Your listing page/ })).toHaveAttribute('href', live.url);
        expect(screen.getByRole('link', { name: /socialrealestate.ai: Live/ })).toHaveAttribute('href', 'https://socialrealestate.ai/l/1');
        expect(screen.getByText('realestate.com.au: Sending')).toBeInTheDocument();
        expect(screen.getByText(/Each portal gets a link here once it shows your home/)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Share it' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Set an open home' })).toHaveAttribute('href', '/seller/inspections');
        expect(screen.getByRole('link', { name: 'Print the QR sign' })).toHaveAttribute('href', '/seller/listings/l1/edit#marketing');
    });

    it('copies the link when the phone has no share sheet, and closes for good', async () => {
        const writeText = vi.fn().mockResolvedValue(undefined);
        Object.defineProperty(navigator, 'share', { value: undefined, configurable: true });
        Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
        render(<ListingLive id="l1" live={live} />);
        fireEvent.click(screen.getByRole('button', { name: 'Share it' }));
        await waitFor(() => expect(screen.getByRole('status')).toHaveTextContent('Link copied.'));
        expect(writeText).toHaveBeenCalledWith(live.url);

        fireEvent.click(screen.getByRole('button', { name: 'Close the message that 12 Bayview Road, Seaview QLD 4000 is live' }));
        expect(post).toHaveBeenCalledWith('/seller/listings/l1/live-seen', {}, { preserveScroll: true });
    });
});
