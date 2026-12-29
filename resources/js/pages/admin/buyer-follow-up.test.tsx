import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, className, ...rest }: { href: string; children: React.ReactNode; className?: string; 'aria-current'?: 'page' }) => (
        <a href={href} className={className} aria-current={rest['aria-current']}>
            {children}
        </a>
    ),
    router: { post: (...a: unknown[]) => post(...a) },
    usePage: () => ({ props: { flash: {} } }),
}));
vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));

import BuyerFollowUp from './buyer-follow-up';
import PrivatePortalFailures from './private-portal-failures';

const page = <T,>(data: T[]) => ({ data, current_page: 1, last_page: 1, total: data.length, prev_page_url: null, next_page_url: null });

describe('Buyer follow-up and Portal publishing (Sprint 69.7)', () => {
    it('asks HQ to call the seller after two days and reminds them in one tap', () => {
        render(
            <BuyerFollowUp
                enquiries={page([
                    {
                        id: 5,
                        buyer: 'Ann',
                        message: 'Still available?',
                        received: '2026-12-26T00:00:00Z',
                        hours: 72,
                        call: true,
                        reminded: '2026-12-27T00:00:00Z',
                        listing: { public_id: 'abc', address: '1 Ocean St, Manly' },
                        seller: { id: 7, name: 'Kim Park', email: 'kim@example.test', phone: '0400 000 001' },
                    },
                ])}
                counts={{ waiting: 3, call: 1 }}
                show=""
                remindAfter={24}
                callAfter={48}
            />,
        );
        expect(screen.getByText(/We email the seller automatically after 24 hours. After 48 hours, give the seller a call./)).toBeInTheDocument();
        expect(screen.getByRole('heading', { name: 'Ann has waited 3 days' })).toBeInTheDocument();
        expect(screen.getByText('Call the seller', { selector: 'span' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Call 0400 000 001' })).toHaveAttribute('href', 'tel:0400 000 001');
        expect(screen.getByRole('link', { name: 'All waiting (3)' })).toHaveAttribute('aria-current', 'page');
        fireEvent.click(screen.getByRole('button', { name: 'Remind Kim Park now' }));
        expect(post).toHaveBeenCalledWith('/admin/private-selling/follow-up/5/remind', {}, { preserveScroll: true });
    });

    it('says so when no buyer is waiting', () => {
        render(<BuyerFollowUp enquiries={page([])} counts={{ waiting: 0, call: 0 }} show="" remindAfter={24} callAfter={48} />);
        expect(screen.getByText('No buyers waiting')).toBeInTheDocument();
    });

    it('shows what the portal wants fixed', () => {
        render(
            <PrivatePortalFailures
                failures={page([
                    {
                        id: 1,
                        portal: 'realestate.com.au',
                        error: null,
                        problems: [{ message: 'At least one photo is needed.', fix: 'Add a photo.' }],
                        attempts: 2,
                        sent: null,
                        listing: { public_id: 'abc', address: '1 Ocean St, Manly' },
                        seller: { id: 7, name: 'Kim Park' },
                    },
                ])}
            />,
        );
        expect(screen.getByRole('heading', { name: 'realestate.com.au turned down 1 Ocean St, Manly' })).toBeInTheDocument();
        expect(screen.getByText('How to fix: Add a photo.')).toBeInTheDocument();
        expect(screen.getByText(/Tried 2 times./)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Open the listing' })).toHaveAttribute('href', '/admin/listings?q=abc');
    });
});
