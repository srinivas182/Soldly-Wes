import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { post: vi.fn(), delete: vi.fn() },
        usePage: () => ({
            url: '/agency/website',
            props: {
                auth: { user: { name: 'Pat', email: 'p@x.test' } },
                currentAgency: { id: 1, name: 'Harbour', role: 'principal' },
                areas: [],
                errors: {},
                flash: { status: null },
            },
        }),
        useForm: <T,>(initial: T) => ({
            data: initial,
            setData: vi.fn(),
            post: vi.fn(),
            put: vi.fn(),
            reset: vi.fn(),
            processing: false,
            errors: {},
        }),
    };
});

import Website, { snippet } from './website';

describe('Your website', () => {
    it('shows the snippet for each key, the WordPress key once, and the main address choice', () => {
        render(
            <Website
                keys={[{ id: 1, key: 'pk_live_abc', domains: ['harbourrealty.com.au'], last_used_at: null }]}
                scriptUrl="https://soldly.test/widget/v1/soldly.js"
                apiUrl="https://soldly.test/api/widget/v1"
                mainSite={{ main_site: 'storefront', website_listing_url: null, storefront_url: 'https://harbour.soldly.test/' }}
                wordpressKey="wp_cl_x.sk_y"
                pluginUrl="/agency/website/wordpress-plugin.zip"
            />,
        );
        expect(screen.getByText(/Works on harbourrealty.com.au/)).toBeInTheDocument();
        expect(screen.getByText(/data-soldly-widget="listings" data-key="pk_live_abc"/)).toBeInTheDocument();
        expect(screen.getByText('wp_cl_x.sk_y')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Download the SoldSolo Listings plugin/ })).toHaveAttribute(
            'href',
            '/agency/website/wordpress-plugin.zip',
        );
        expect(screen.getByLabelText(/My SoldSolo storefront/)).toBeChecked();
        expect(snippet('https://s/soldly.js', 'pk', 'sold')).toContain('data-soldly-widget="sold"');
    });
});
