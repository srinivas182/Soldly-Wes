import { render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, className, ...rest }: { href: string; children: React.ReactNode; className?: string; 'aria-current'?: 'page' }) => (
        <a href={href} className={className} aria-current={rest['aria-current']}>
            {children}
        </a>
    ),
    router: { get: vi.fn(), post: (...a: unknown[]) => post(...a) },
    usePage: () => ({ props: { flash: {} } }),
}));
vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));

import AssistedSellers from './assisted-sellers';
import PrivateSeller from './private-seller';
import PrivateSellers from './private-sellers';

const page = <T,>(data: T[]) => ({ data, current_page: 1, last_page: 1, total: data.length, prev_page_url: null, next_page_url: null });

describe('HQ private seller pages (Sprint 69.6)', () => {
    it('lists sellers with their latest listing, what they paid and their agent', () => {
        render(
            <PrivateSellers
                sellers={page([
                    {
                        id: 7,
                        name: 'Kim Park',
                        email: 'kim@example.test',
                        listings: 2,
                        latest: { address: '1 Ocean St, Manly', status: 'For sale', package: 'Essentials' },
                        paid_cents: 76450,
                        agency: null,
                        joined: '2026-12-01T00:00:00Z',
                    },
                ])}
                filters={{ q: '', stage: '' }}
                stages={[{ value: 'active', label: 'For sale' }]}
            />,
        );
        expect(screen.getByRole('link', { name: 'Sellers' })).toHaveAttribute('aria-current', 'page');
        expect(screen.getByRole('heading', { name: '1 seller' })).toBeInTheDocument();
        const row = screen.getByRole('link', { name: /Kim Park/ });
        expect(row).toHaveAttribute('href', '/admin/private-selling/sellers/7');
        expect(within(row).getByText('For sale, Essentials, 2 listings')).toBeInTheDocument();
        expect(within(row).getByText('$764.50')).toBeInTheDocument();
        expect(within(row).getByText('None')).toBeInTheDocument();
    });

    it('says what to try when a search finds nobody', () => {
        render(<PrivateSellers sellers={page([])} filters={{ q: 'zed', stage: '' }} stages={[]} />);
        expect(screen.getByText('No sellers match')).toBeInTheDocument();
        expect(screen.getByText('Try another name, or choose Any stage.')).toBeInTheDocument();
    });

    it('shows one seller’s whole story with ways to reach them', () => {
        render(
            <PrivateSeller
                seller={{ id: 7, name: 'Kim Park', email: 'kim@example.test', phone: '0400 000 000', joined: '2026-12-01T00:00:00Z' }}
                listings={[
                    {
                        id: 1,
                        public_id: 'abc',
                        address: '1 Ocean St, Manly',
                        status: 'For sale',
                        package: null,
                        created: '2026-12-02T00:00:00Z',
                        enquiries: 3,
                        unanswered: 1,
                    },
                ]}
                orders={[
                    {
                        id: 'o1',
                        kind: 'seller_package',
                        status: 'partly_refunded',
                        total_cents: 76450,
                        refunded_cents: 10000,
                        created: '2026-12-02T00:00:00Z',
                    },
                ]}
                assisted={[
                    {
                        id: 2,
                        address: '1 Ocean St',
                        suburb: 'Manly NSW',
                        status: 'Agency connected',
                        agencies: ['Harbour Realty'],
                        received: '2026-12-03T00:00:00Z',
                    },
                ]}
                questions={[]}
            />,
        );
        expect(screen.getByRole('link', { name: 'Email kim@example.test' })).toHaveAttribute('href', 'mailto:kim@example.test');
        expect(screen.getByRole('link', { name: 'Call 0400 000 000' })).toHaveAttribute('href', 'tel:0400 000 000');
        expect(screen.getByRole('link', { name: '1 Ocean St, Manly' })).toHaveAttribute('href', '/admin/listings?q=abc');
        expect(screen.getByText(', 1 not answered')).toBeInTheDocument();
        expect(screen.getByText('Partly refunded, $100 refunded')).toBeInTheDocument();
        expect(screen.getByText(/Connected to Harbour Realty/)).toBeInTheDocument();
        expect(screen.getByText('No questions from this seller.')).toBeInTheDocument();
    });

    it('filters assisted sellers and flags the ones no agency has taken', () => {
        render(
            <AssistedSellers
                requests={page([
                    {
                        id: 3,
                        name: 'Nobody Yet',
                        email: 'n@example.test',
                        phone: null,
                        address: '2 Ocean St',
                        suburb: 'Manly NSW',
                        type: 'house',
                        timing: 'In the next 3 months',
                        message: 'Need help',
                        status: 'No agency yet',
                        agencies: [],
                        received: '2026-12-03T00:00:00Z',
                        closes: '2026-12-10T00:00:00Z',
                    },
                ])}
                counts={{ nobody: 1, waiting: 0, connected: 4 }}
                filters={{ show: 'nobody', q: '' }}
            />,
        );
        expect(screen.getByRole('link', { name: 'No agency yet (1)' })).toHaveAttribute('aria-current', 'page');
        expect(screen.getByRole('link', { name: 'Connected (4)' })).not.toHaveAttribute('aria-current');
        expect(screen.getByText('2 Ocean St, Manly NSW. House. In the next 3 months.')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Email Nobody Yet' })).toHaveAttribute('href', 'mailto:n@example.test');
        expect(screen.getByText(/Offer open until/)).toBeInTheDocument();
    });

    it('lets a super admin credit a lead fee after a confirmation', () => {
        vi.spyOn(window, 'confirm').mockReturnValue(true);
        const credit = {
            id: 9,
            agency: 'Sam Realty',
            agent: 'Sam',
            seller: 'Kate Wilson',
            email: 'kate@example.com',
            phone: '0412 345 678',
            suburb: 'Manly NSW',
            fee_cents: 10890,
            reason: 'Called four times, no answer.',
            accepted: '2026-12-20T00:00:00Z',
            requested: '2026-12-22T00:00:00Z',
        };
        const { rerender } = render(
            <AssistedSellers
                requests={page([])}
                counts={{ nobody: 0, waiting: 0, connected: 1 }}
                filters={{ show: '', q: '' }}
                credits={[credit]}
                canDecide
            />,
        );
        expect(screen.getByRole('heading', { name: 'Agencies asking for a lead fee back (1)' })).toBeInTheDocument();
        expect(screen.getByText('Sam Realty (Sam) paid $108.90 for Kate Wilson, Manly NSW')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Call the seller' })).toHaveAttribute('href', 'tel:0412 345 678');
        screen.getByRole('button', { name: 'Credit the fee' }).click();
        expect(post).toHaveBeenCalledWith('/admin/private-selling/assisted/credits/9', { credit: true }, { preserveScroll: true });

        rerender(
            <AssistedSellers requests={page([])} counts={{ nobody: 0, waiting: 0, connected: 1 }} filters={{ show: '', q: '' }} credits={[credit]} />,
        );
        expect(screen.queryByRole('button', { name: 'Credit the fee' })).toBeNull();
        expect(screen.getByText('A super admin decides.')).toBeInTheDocument();
    });
});
