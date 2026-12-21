import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const state = vi.hoisted(() => ({ role: 'principal' }));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...props }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    router: { post: vi.fn() },
    usePage: () => ({
        url: '/agency',
        props: {
            auth: { user: { name: 'Jess Morgan', email: 'jess@example.com' } },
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

        expect(screen.getByRole('link', { name: 'Agencies' })).toHaveAttribute('href', '/admin/agencies');
        expect(screen.queryByRole('link', { name: 'Listings' })).toBeNull();
        expect(screen.queryByText('Soon')).toBeNull();
    });

    it('links Brand and marketing for agencies (Sprint 12.1)', () => {
        render(
            <BackOfficeShell area="agency" title="Agency dashboard">
                <p>Content</p>
            </BackOfficeShell>,
        );

        expect(screen.getByRole('link', { name: /Brand and marketing/ }).getAttribute('href')).toBe('/agency/marketing');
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
        expect(screen.queryByRole('link', { name: 'Website builder' })).toBeNull();
        expect(screen.queryByRole('link', { name: 'Revenue and growth' })).toBeNull();
        expect(screen.queryByRole('link', { name: 'Cells' })).toBeNull();
        expect(screen.getByRole('link', { name: 'Billing and payments' })).toHaveAttribute('href', '/admin/billing');
        expect(screen.getByRole('link', { name: 'Agent tools' })).toHaveAttribute('href', '/admin/agent-tools');
    });

    it('shows assistants only the agency pages they use (Sprint 48.12)', () => {
        state.role = 'assistant';
        render(
            <BackOfficeShell area="agency" title="Agency dashboard">
                <p>Content</p>
            </BackOfficeShell>,
        );
        for (const hidden of ['Billing', 'Payments', 'Packages & pricing', 'Team', 'Storefront', 'Approvals', 'Contacts', 'Brand and marketing']) {
            expect(screen.queryByRole('link', { name: hidden })).toBeNull();
        }
        expect(screen.getByRole('link', { name: 'Newsletters' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Inbox' })).toBeInTheDocument();
        state.role = 'principal';
    });

    it('shows Billing to the principal only', () => {
        state.role = 'admin';
        const { unmount } = render(
            <BackOfficeShell area="agency" title="Agency dashboard">
                <p>Content</p>
            </BackOfficeShell>,
        );
        expect(screen.queryByRole('link', { name: 'Billing' })).toBeNull();
        expect(screen.getByRole('link', { name: 'Team' })).toBeInTheDocument();
        unmount();
        state.role = 'principal';
        render(
            <BackOfficeShell area="agency" title="Agency dashboard">
                <p>Content</p>
            </BackOfficeShell>,
        );
        expect(screen.getByRole('link', { name: 'Billing' })).toBeInTheDocument();
    });
});
