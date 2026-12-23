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
        url: '/settings/password',
        props: {
            auth: { user: { name: 'Sam Admin', email: 'admin@example.com' } },
            currentAgency: null,
            name: 'SoldSolo',
            brand: { name: 'SoldSolo', platformUrl: 'https://soldsolo.com.au' },
            settingsArea: 'admin',
            areas: [{ key: 'admin', label: 'SoldSolo admin', path: '/admin' }],
        },
    }),
}));

import SettingsLayout from './layout';

describe('SettingsLayout (Sprint 20.1)', () => {
    it('opens inside the area the person came from, with its menu and the settings tabs', () => {
        render(
            <SettingsLayout title="Password">
                <p>Form</p>
            </SettingsLayout>,
        );

        // The admin menu is there, so there is a way back.
        expect(screen.getByRole('link', { name: 'Command centre', hidden: true })).toHaveAttribute('href', '/admin');
        expect(screen.getByRole('link', { name: 'Password' })).toHaveAttribute('aria-current', 'page');
        expect(screen.getByRole('main')).toHaveTextContent('Form');
        // No starter-kit links.
        expect(screen.queryByRole('link', { name: 'Repository' })).toBeNull();
        expect(screen.queryByRole('link', { name: 'Documentation' })).toBeNull();
    });
});
