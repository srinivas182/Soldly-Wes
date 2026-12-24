import { fireEvent, render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const state = vi.hoisted(() => ({
    role: 'principal',
    url: '/agency',
    counts: {} as Record<string, number>,
    credits: null as null | { left: number; included: number; used: number; percent_used: number; href: string | null },
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...props }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    router: { post: vi.fn() },
    usePage: () => ({
        url: state.url,
        props: {
            auth: { user: { name: 'Jess Morgan', email: 'jess@example.com' }, whatsNew: 2 },
            menuCounts: state.counts,
            aiCredits: state.credits,
            currentAgency: { id: 1, name: 'Northbank Property', role: state.role },
            name: 'SoldSolo',
            brand: { name: 'SoldSolo', platformUrl: 'https://soldsolo.com.au' },
            areas: [
                { key: 'agency', label: 'Agency', path: '/agency' },
                { key: 'agent', label: 'Agent', path: '/agent' },
                { key: 'buyer', label: 'My home search', path: '/buyer' },
            ],
        },
    }),
}));

import BackOfficeShell from './back-office-shell';

describe('BackOfficeShell', () => {
    it('renders the skip link, the main landmark and marks the current page', () => {
        render(
            <BackOfficeShell area="agency" title="Agency dashboard">
                <p>Content</p>
            </BackOfficeShell>,
        );

        expect(screen.getByText('Skip to main content')).toHaveAttribute('href', '#main');
        expect(screen.getByRole('main')).toHaveTextContent('Content');
        expect(screen.getByRole('link', { name: 'Dashboard' })).toHaveAttribute('aria-current', 'page');
    });

    it('gives the side menu its own quiet scrollbar (Sprint 27.3)', () => {
        render(
            <BackOfficeShell area="agency" title="Agency dashboard">
                <p>Content</p>
            </BackOfficeShell>,
        );

        expect(screen.getAllByRole('navigation', { name: 'Main menu' })[0]).toHaveClass('scrollbar-menu', 'overflow-y-auto');
    });

    it('keeps the name and Sign out button on screen on short windows (tester report, 18 Dec 2026)', () => {
        render(
            <BackOfficeShell area="admin" title="Overview">
                <p>Content</p>
            </BackOfficeShell>,
        );

        // A flex child only scrolls if it may shrink below its content; without min-h-0 the menu
        // pushed the footer below the bottom of the window.
        expect(screen.getAllByRole('navigation', { name: 'Main menu' })[0]).toHaveClass('min-h-0', 'flex-1');
        expect(screen.getAllByRole('button', { name: 'Sign out' })[0].parentElement).toHaveClass('shrink-0');
    });

    it('has no Soon items left, and no HQ private-sale pages (Sprint 21.1, 52.1)', () => {
        render(
            <BackOfficeShell area="admin" title="Overview">
                <p>Content</p>
            </BackOfficeShell>,
        );

        expect(screen.getByRole('link', { name: 'Agencies', hidden: true })).toHaveAttribute('href', '/admin/agencies');
        expect(screen.queryByRole('link', { name: 'Listings', hidden: true })).toBeNull();
        expect(screen.queryByText('Soon')).toBeNull();
    });

    it('links Brand and marketing for agencies (Sprint 12.1)', () => {
        render(
            <BackOfficeShell area="agency" title="Agency dashboard">
                <p>Content</p>
            </BackOfficeShell>,
        );

        expect(screen.getByRole('link', { name: /Brand and marketing/, hidden: true }).getAttribute('href')).toBe('/agency/marketing');
    });

    it('lets people switch to their other areas', () => {
        render(
            <BackOfficeShell area="agency" title="Agency dashboard">
                <p>Content</p>
            </BackOfficeShell>,
        );

        expect(screen.getByRole('link', { name: 'Agent' })).toHaveAttribute('href', '/agent');
        expect(screen.getByRole('link', { name: 'My home search' })).toHaveAttribute('href', '/buyer');
        expect(screen.getAllByText('Northbank Property')[0]).toBeInTheDocument();
    });

    it('shows where you are, a help link and a slim footer (Sprint 19.7)', () => {
        render(
            <BackOfficeShell area="agency" title="Agency dashboard">
                <p>Content</p>
            </BackOfficeShell>,
        );

        expect(screen.getAllByText('Northbank Property').length).toBeGreaterThan(1);
        expect(screen.getByRole('link', { name: 'Help' })).toHaveAttribute('href', 'https://soldsolo.com.au/help');
        const footer = screen.getByRole('contentinfo');
        expect(footer).toHaveTextContent('Hosted in Australia');
        expect(screen.getByRole('link', { name: 'Privacy' })).toHaveAttribute('href', '/privacy');
    });

    it('hides super-admin-only items from support staff (Sprint 20.3)', () => {
        render(
            <BackOfficeShell area="admin" title="Overview">
                <p>Content</p>
            </BackOfficeShell>,
        );

        // The mocked user is not a super admin.
        expect(screen.queryByRole('link', { name: 'Website builder', hidden: true })).toBeNull();
        expect(screen.queryByRole('link', { name: 'Revenue and growth', hidden: true })).toBeNull();
        expect(screen.queryByRole('link', { name: 'Cells', hidden: true })).toBeNull();
        expect(screen.getByRole('link', { name: 'Billing and payments', hidden: true })).toHaveAttribute('href', '/admin/billing');
        expect(screen.getByRole('link', { name: 'Agent tools', hidden: true })).toHaveAttribute('href', '/admin/agent-tools');
    });

    it('shows assistants only the agency pages they use (Sprint 48.12)', () => {
        state.role = 'assistant';
        render(
            <BackOfficeShell area="agency" title="Agency dashboard">
                <p>Content</p>
            </BackOfficeShell>,
        );
        for (const hidden of ['Billing', 'Payments', 'Packages and pricing', 'Team', 'Website', 'Approvals', 'Contacts', 'Brand and marketing']) {
            expect(screen.queryByRole('link', { name: hidden, hidden: true })).toBeNull();
        }
        expect(screen.getByRole('link', { name: 'Newsletters', hidden: true })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Inbox', hidden: true })).toBeInTheDocument();
        state.role = 'principal';
    });

    it('shows Billing to the principal only', () => {
        state.role = 'admin';
        const { unmount } = render(
            <BackOfficeShell area="agency" title="Agency dashboard">
                <p>Content</p>
            </BackOfficeShell>,
        );
        expect(screen.queryByRole('link', { name: 'Billing', hidden: true })).toBeNull();
        expect(screen.getByRole('link', { name: 'Team', hidden: true })).toBeInTheDocument();
        unmount();
        state.role = 'principal';
        render(
            <BackOfficeShell area="agency" title="Agency dashboard">
                <p>Content</p>
            </BackOfficeShell>,
        );
        expect(screen.getByRole('link', { name: 'Billing', hidden: true })).toBeInTheDocument();
    });

    it('groups the agency menu under headings that open and close, and remembers the choice (Sprint 53.3)', () => {
        window.localStorage.clear();
        state.url = '/agency/storefront';
        const { unmount } = render(
            <BackOfficeShell area="agency" title="Storefront">
                <p>Content</p>
            </BackOfficeShell>,
        );
        const menu = screen.getByRole('navigation', { name: 'Main menu' });
        // The group with the current page is open; Today is open the first time; the rest are closed.
        expect(within(menu).getByRole('button', { name: 'Website' })).toHaveAttribute('aria-expanded', 'true');
        expect(within(menu).getByRole('link', { name: 'Website' })).toHaveAttribute('aria-current', 'page');
        expect(within(menu).getByRole('button', { name: 'Today' })).toHaveAttribute('aria-expanded', 'true');
        const learning = within(menu).getByRole('button', { name: /Help and learning/ });
        expect(learning).toHaveAttribute('aria-expanded', 'false');
        expect(within(menu).queryByRole('link', { name: 'Academy' })).toBeNull();

        // Academy and the links that sat under the menu are in Help and learning.
        fireEvent.click(learning);
        expect(within(menu).getByRole('link', { name: 'Academy' })).toHaveAttribute('href', '/agency/academy');
        expect(within(menu).getByRole('link', { name: 'Refer and earn' })).toHaveAttribute('href', '/agency/partner');
        expect(within(menu).getByRole('link', { name: 'Share an idea or report a problem' })).toHaveAttribute('href', '/agency/ideas');
        expect(within(menu).getByRole('link', { name: /What’s new/ })).toHaveTextContent('2 waiting');
        fireEvent.click(within(menu).getByRole('button', { name: 'Today' }));
        unmount();

        render(
            <BackOfficeShell area="agency" title="Storefront">
                <p>Content</p>
            </BackOfficeShell>,
        );
        const again = screen.getByRole('navigation', { name: 'Main menu' });
        expect(within(again).getByRole('button', { name: /Help and learning/ })).toHaveAttribute('aria-expanded', 'true');
        expect(within(again).getByRole('button', { name: 'Today' })).toHaveAttribute('aria-expanded', 'false');
        state.url = '/agency';
        window.localStorage.clear();
    });

    it('shows the numbers waiting on the item, and the sum on a closed group (Sprint 53.4)', () => {
        window.localStorage.clear();
        state.url = '/agency/storefront';
        state.counts = { leads: 3, inbox: 2, offers: 1 };
        render(
            <BackOfficeShell area="agency" title="Storefront">
                <p>Content</p>
            </BackOfficeShell>,
        );
        const menu = screen.getByRole('navigation', { name: 'Main menu' });
        expect(within(menu).getByRole('link', { name: /New leads/ })).toHaveTextContent('3 waiting');
        expect(within(menu).getByRole('link', { name: /Inbox/ })).toHaveTextContent('2 waiting');
        // Sales is closed, so its heading carries the offer waiting.
        expect(within(menu).getByRole('button', { name: /Sales/ })).toHaveTextContent('1 waiting');
        state.counts = {};
        state.url = '/agency';
    });

    it('keeps the menu where it was scrolled to when the next page opens (Sprint 54.1)', () => {
        window.sessionStorage.clear();
        const { unmount } = render(
            <BackOfficeShell area="agency" title="Dashboard">
                <p>Content</p>
            </BackOfficeShell>,
        );
        const menu = screen.getByRole('navigation', { name: 'Main menu' });
        menu.scrollTop = 240;
        fireEvent.scroll(menu);
        unmount();
        render(
            <BackOfficeShell area="agency" title="Dashboard">
                <p>Content</p>
            </BackOfficeShell>,
        );
        expect(screen.getByRole('navigation', { name: 'Main menu' }).scrollTop).toBe(240);
        window.sessionStorage.clear();
    });

    it('shows the AI credits left in the top bar, amber when running low (Sprint 54.4, moved in 61.1)', () => {
        state.credits = { left: 997, included: 1000, used: 3, percent_used: 0, href: '/agency/ai-credits' };
        const { unmount } = render(
            <BackOfficeShell area="agency" title="Dashboard">
                <p>Content</p>
            </BackOfficeShell>,
        );
        expect(screen.getAllByRole('link', { name: 'AI credits: 997 left, 3 used this month' })[0]).toHaveAttribute('href', '/agency/ai-credits');
        unmount();
        state.credits = { left: 50, included: 1000, used: 950, percent_used: 95, href: null };
        render(
            <BackOfficeShell area="agent" title="Dashboard">
                <p>Content</p>
            </BackOfficeShell>,
        );
        expect(screen.getByRole('img', { name: 'AI credits: 50 left, 950 used this month' })).toHaveAttribute(
            'title',
            '950 used this month. Running low.',
        );
        state.credits = null;
    });
});
