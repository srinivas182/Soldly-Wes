import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { post: vi.fn() },
        usePage: () => ({
            url: '/agency/storefront',
            props: {
                auth: { user: { name: 'Pat', email: 'pat@example.com' } },
                currentAgency: { id: 1, name: 'Harbour Realty', role: 'principal' },
                areas: [],
                errors: {},
                flash: { status: null },
            },
        }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                setData: (key: keyof T | ((d: T) => T), value?: unknown) =>
                    setState((d) => (typeof key === 'function' ? key(d) : { ...d, [key]: value })),
                post: (...args: unknown[]) => post(...args, data),
                put: vi.fn(),
                processing: false,
                errors: {} as Record<string, string>,
            };
        },
    };
});

import { contrastRatio } from '@/lib/brand';

import StorefrontEditor, { accessibleShade } from './storefront-editor';

const props = {
    area: 'agency' as const,
    storefront: {
        name: 'Harbour Private Sale',
        tagline: 'Sell with Harbour',
        primary_color: '#1F5C4A',
        logo_url: null,
        hero_url: null,
        about: null,
        contact: {},
        social_links: {},
        brochure_layout: 'classic',
        url: 'https://harbour.soldsolo.com.au/',
        is_house: false,
        show_on_main_site: true,
    },
    accent: '#1F5C4A',
    layouts: { classic: 'Classic', photo_led: 'Photo-led', compact: 'Compact' },
    social: ['facebook', 'instagram'],
    team: [{ user_id: 2, name: 'Alex Agent', title: null, phone: null, show: false, role: 'agent' }],
    mainSiteUrl: 'https://soldsolo.com.au/buy',
};

describe('Storefront editor', () => {
    it('lets an agency keep its listings off the main site search', () => {
        render(<StorefrontEditor {...props} />);
        const box = screen.getByLabelText(/Show our listings in the main site's search/);
        expect(box).toBeChecked();
        fireEvent.click(box);
        expect(box).not.toBeChecked();
    });

    it('does not offer the main site switch on SoldSolo’s own storefront', () => {
        render(<StorefrontEditor {...props} area="admin" storefront={{ ...props.storefront, is_house: true }} />);
        expect(screen.queryByLabelText(/Show our listings in the main site's search/)).not.toBeInTheDocument();
    });

    it('previews changes live and explains light colours', () => {
        render(<StorefrontEditor {...props} />);

        const preview = screen.getByRole('img', { name: 'Preview on a phone' });
        expect(preview).toHaveTextContent('Sell with Harbour');
        fireEvent.change(screen.getByLabelText(/Tagline/), { target: { value: 'Your home, your sale' } });
        expect(preview).toHaveTextContent('Your home, your sale');

        expect(screen.queryByText(/This colour is light/)).not.toBeInTheDocument();
        fireEvent.change(screen.getByLabelText('Pick a brand colour'), { target: { value: '#f5c542' } });
        expect(screen.getByText(/This colour is light/)).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: 'Desktop' }));
        expect(screen.getByRole('img', { name: 'Preview on a desktop' })).toBeInTheDocument();

        fireEvent.click(screen.getByLabelText('Compact'));
        fireEvent.click(screen.getByRole('button', { name: 'Save storefront' }));
        expect(post).toHaveBeenCalledWith(
            '/agency/storefront',
            expect.objectContaining({ forceFormData: true }),
            expect.objectContaining({ primary_color: '#F5C542', brochure_layout: 'compact', tagline: 'Your home, your sale' }),
        );
        expect(screen.getByLabelText('Show Alex Agent')).not.toBeChecked();
    });

    it('darkens a light colour until white text on it is readable', () => {
        const shade = accessibleShade('#F5C542');
        expect(contrastRatio(shade, '#ffffff')).toBeGreaterThanOrEqual(4.5);
        expect(accessibleShade('#1F5C4A')).toBe('#1F5C4A');
    });
});
