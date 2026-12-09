import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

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
            currentAgency: { id: 1, name: 'Northbank Property', role: 'principal' },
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

    it('shows later-sprint items as Soon and not as links', () => {
        render(
            <BackOfficeShell area="agency" title="Agency dashboard">
                <p>Content</p>
            </BackOfficeShell>,
        );

        expect(screen.queryByRole('link', { name: /Templates & brand kit/ })).toBeNull();
        expect(screen.getAllByText('Soon').length).toBeGreaterThan(0);
    });

    it('lets people switch to their other areas', () => {
        render(
            <BackOfficeShell area="agency" title="Agency dashboard">
                <p>Content</p>
            </BackOfficeShell>,
        );

        expect(screen.getByRole('link', { name: 'Agent' })).toHaveAttribute('href', '/agent');
        expect(screen.getByRole('link', { name: 'My home search' })).toHaveAttribute('href', '/buyer');
        expect(screen.getByText('Northbank Property')).toBeInTheDocument();
    });
});
