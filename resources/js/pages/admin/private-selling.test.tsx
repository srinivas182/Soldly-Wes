import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const put = vi.fn();
vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    router: { put: (...a: unknown[]) => put(...a) },
    usePage: () => ({ props: { flash: {} } }),
}));
vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));

import PrivateSelling, { type PrivateSellingProps } from './private-selling';

const props: PrivateSellingProps = {
    open: false,
    canSwitch: true,
    counts: {
        live: 2,
        awaiting: 2,
        drafts: 3,
        sold: 1,
        orders_month: 1,
        revenue_month_cents: 71500,
        assisted_open: 1,
        nobody_yet: 1,
        questions: 3,
        unanswered: 0,
    },
    needs: [
        { label: '2 listings wait for HQ to check before going live', href: '/admin/listings?owner=private&status=pending_approval', tone: 'alert' },
        { label: '3 new questions from home owners', href: '/admin/enquiries?type=seller', tone: 'normal' },
    ],
    stages: [
        { label: 'Drafts', count: 3 },
        { label: 'Waiting for HQ', count: 2 },
        { label: 'Live', count: 2 },
        { label: 'Sold', count: 1 },
    ],
    assisted: [
        { id: 1, name: 'Kim Park', suburb: 'Manly NSW', type: 'house', timing: 'In the next 3 months', status: 'No agency yet', received: null },
    ],
    questions: [{ id: 2, name: 'Helen Wu', message: 'How long until my listing is on realestate.com.au?', received: null }],
};

describe('HQ private selling desk (Sprint 69.5)', () => {
    it('puts what waits first, with each line opening the work', () => {
        render(<PrivateSelling {...props} />);
        expect(screen.getByRole('heading', { name: 'Needs you now' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /2 listings wait for HQ/ })).toHaveAttribute(
            'href',
            '/admin/listings?owner=private&status=pending_approval',
        );
        expect(screen.getByText('$715')).toBeInTheDocument();
        expect(screen.getByText('No agency yet')).toBeInTheDocument();
        expect(screen.getByText('Helen Wu')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Questions from home owners/ })).toHaveAttribute('href', '/admin/enquiries?type=seller');
    });

    it('lets a super admin open private selling after confirming, and tells others who can', () => {
        vi.spyOn(window, 'confirm').mockReturnValue(true);
        render(<PrivateSelling {...props} />);
        expect(screen.getByRole('heading', { name: 'Private selling is closed' })).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Open private selling' }));
        expect(put).toHaveBeenCalledWith('/admin/private-selling/open', { open: true }, { preserveScroll: true });

        render(<PrivateSelling {...props} canSwitch={false} />);
        expect(screen.getByText('A super admin can open or close it.')).toBeInTheDocument();
    });
});
