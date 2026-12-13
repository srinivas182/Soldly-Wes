import { render, screen } from '@testing-library/react';
import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';

const { router } = vi.hoisted(() => ({ router: { post: vi.fn(), delete: vi.fn(), reload: vi.fn(), put: vi.fn() } }));

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    router,
    usePage: () => ({ props: { flash: { status: null }, errors: {}, auth: { user: null }, areas: [], currentAgency: null } }),
    useForm: <T extends Record<string, unknown>>(initial: T) => {
        const [data, setAll] = useState(initial);
        return {
            data,
            setData: (k: keyof T, v: unknown) => setAll((d) => ({ ...d, [k]: v })),
            post: vi.fn(),
            put: vi.fn(),
            processing: false,
            errors: {},
            reset: vi.fn(),
        };
    },
}));
vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@/components/soldly/storefront-tabs', () => ({ StorefrontTabs: () => null }));

import WebsiteIndex from './index';

const base = {
    base: '/agency/website-builder',
    shell: 'agency' as const,
    sites: { storefront: 'Harbour' },
    site: { key: 'storefront', label: 'Harbour', url: 'https://harbour.test' },
    pages: [{ id: 1, title: 'Home', path: '/', home: true, in_menu: false, status: 'live' as const, published_at: null, updated_at: null }],
    settings: { draft: {}, live: true, published_at: null, preview: null },
    fonts: {},
};

describe('Ready-made websites and page limits (Sprint 30.7)', () => {
    it('shows pages used, template pictures, preview links and locked templates', () => {
        vi.spyOn(window, 'confirm').mockReturnValue(true);
        render(
            <WebsiteIndex
                {...base}
                themeEditable={false}
                pageLimit={10}
                pagesUsed={9}
                templates={[
                    { key: 'modern', name: 'Modern', description: 'Photo banner', pages: ['Home', 'Selling'], allowed: true },
                    { key: 'prestige', name: 'Prestige', description: 'Premium', pages: ['Home'], allowed: false },
                ]}
            />,
        );

        expect(screen.getByText('9 of 10')).toBeInTheDocument();
        expect(screen.getByRole('progressbar', { name: 'Pages used' })).toHaveAttribute('aria-valuenow', '9');
        expect(screen.getByRole('link', { name: 'More pages' })).toHaveAttribute('href', '/agency/billing');
        expect(screen.getByAltText("Preview of the Modern template's home page")).toHaveAttribute(
            'src',
            '/images/site-templates/previews/modern.jpg',
        );
        expect(screen.getByRole('link', { name: /Preview\s*Modern/ })).toHaveAttribute(
            'href',
            '/agency/website-builder/templates/modern/preview?site=storefront',
        );
        screen.getByRole('button', { name: 'Use Modern' }).click();
        expect(router.post).toHaveBeenCalledWith('/agency/website-builder/templates/modern/apply?site=storefront', {}, expect.anything());
        expect(screen.queryByRole('button', { name: 'Use Prestige' })).not.toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Available on a bigger plan' })).toBeInTheDocument();
    });
});
