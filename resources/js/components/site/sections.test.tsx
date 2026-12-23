import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    router: { get: vi.fn(), post: vi.fn() },
    usePage: () => ({ props: { storefront: { name: 'Real Estate Geelong', contact: { phone: '03 5221 0000' } } } }),
}));

import { MessageSent, RichText, SiteSections, videoEmbed } from './sections';

describe('Website builder sections', () => {
    it('renders sections in order and leaves hidden ones out', () => {
        render(
            <SiteSections
                live={{}}
                sections={[
                    {
                        id: 'a1',
                        type: 'hero',
                        data: {
                            heading: 'Sell smarter',
                            text: 'Private sale.',
                            primary_label: 'Start',
                            primary_href: '/register',
                            style: 'centered',
                        },
                    },
                    { id: 'a2', type: 'cta', hidden: true, data: { heading: 'Hidden band' } },
                    { id: 'a3', type: 'steps', data: { heading: 'How it works', items: [{ title: 'One', text: 'First' }] } },
                    { id: 'a4', type: 'unknown-type', data: {} },
                ]}
            />,
        );

        expect(screen.getByRole('heading', { level: 1, name: 'Sell smarter' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Start' })).toHaveAttribute('href', '/register');
        expect(screen.queryByText('Hidden band')).not.toBeInTheDocument();
        expect(screen.getByRole('heading', { name: 'How it works' })).toBeInTheDocument();
    });

    it('shows live prices and never invents results', () => {
        render(
            <SiteSections
                live={{
                    pricing: {
                        kind: 'plans',
                        items: [
                            {
                                slug: 'pro',
                                name: 'Pro',
                                summary: 'For growing agencies',
                                monthly_price_cents: 22900,
                                features: ['Own domain'],
                                highlighted: true,
                            },
                        ],
                    },
                    results: { ready: false, needed: 5, count: 2, median_days: null, price_vs_guide: null },
                }}
                sections={[
                    { id: 'p1', type: 'pricing', data: { heading: 'Plans' } },
                    { id: 'r1', type: 'results', data: { heading: 'Our results' } },
                ]}
            />,
        );

        expect(screen.getByText('Most popular')).toBeInTheDocument();
        expect(screen.getByText('$229')).toBeInTheDocument();
        expect(screen.getByText(/once there are 5 settled sales/)).toBeInTheDocument();
    });

    it('turns simple marks into text, never HTML', () => {
        const { container } = render(
            <RichText
                text={'We are **fair**. See [pricing](/#pricing).\n\n- One\n- Two\n\n<img src=x onerror=alert(1)> [bad](javascript:alert(1))'}
            />,
        );

        expect(screen.getByText('fair').tagName).toBe('STRONG');
        expect(screen.getByRole('link', { name: 'pricing' })).toHaveAttribute('href', '/#pricing');
        expect(screen.getAllByRole('listitem')).toHaveLength(2);
        expect(container.querySelector('img')).toBeNull();
        expect(screen.queryByRole('link', { name: 'bad' })).not.toBeInTheDocument();
    });

    it('makes the main hero button white on a dark hero so it stands out (Sprint 20.3)', () => {
        render(
            <SiteSections
                live={{}}
                sections={[
                    {
                        id: 'h1',
                        type: 'hero',
                        data: { heading: 'Win sellers', primary_label: 'Start free trial', primary_href: '/agencies/join', style: 'dark' },
                    },
                ]}
            />,
        );

        const button = screen.getByRole('link', { name: 'Start free trial' });
        expect(button.className).toContain('bg-white');
        expect(button.className).not.toContain('bg-[var(--site-primary)]');
    });

    it('renders the Sprint 30.5 sections from real data, and leaves empty ones out', () => {
        const { container } = render(
            <SiteSections
                live={{
                    testimonials: [{ name: 'Jo', role: 'Seller', rating: 5, text: 'Sold in two weeks.' }],
                    suburbs: { s1: { name: 'Manly', for_sale: 4, sold: 9, search_url: '/properties?suburb=Manly' } },
                }}
                sections={[
                    { id: 't1', type: 'testimonials', data: { heading: 'What clients say', count: '3' } },
                    { id: 's1', type: 'suburb_profile', data: { heading: 'Living in Manly', suburb: 'Manly', text: 'Beaches.' } },
                    { id: 'v1', type: 'video', data: { heading: 'Watch', url: 'https://youtu.be/abcdefghijk' } },
                    { id: 'v2', type: 'video', data: { heading: 'Not a video', url: 'https://example.com/x' } },
                    { id: 'm1', type: 'map', data: { heading: 'Find us', address: '1 Bay St, Manly NSW 2095' } },
                    { id: 'c1', type: 'two_columns', data: { left_heading: 'Sellers', left_text: 'A', right_heading: 'Buyers', right_text: 'B' } },
                    {
                        id: 'l1',
                        type: 'logo_strip',
                        data: { heading: 'Members of', items: [{ image: 'https://x.test/reiq.png', name: 'REIQ', href: '' }] },
                    },
                    { id: 'p1', type: 'cta', hide_mobile: true, data: { heading: 'Only on bigger screens' } },
                ]}
            />,
        );

        expect(screen.getByText('Sold in two weeks.')).toBeInTheDocument();
        expect(screen.getByLabelText('5 out of 5 stars')).toBeInTheDocument();
        expect(screen.getByText('Sold this year').nextSibling).toHaveTextContent('9');
        expect(screen.getByRole('link', { name: 'Homes for sale in Manly' })).toHaveAttribute('href', '/properties?suburb=Manly');
        expect(screen.getByTitle('Watch')).toHaveAttribute('src', 'https://www.youtube-nocookie.com/embed/abcdefghijk');
        expect(screen.queryByText('Not a video')).not.toBeInTheDocument();
        expect(screen.getByTitle('Map of 1 Bay St, Manly NSW 2095')).toBeInTheDocument();
        expect(screen.getByRole('heading', { name: 'Buyers' })).toBeInTheDocument();
        expect(screen.getByRole('img', { name: 'REIQ' })).toBeInTheDocument();
        expect(container.querySelector('#p1')?.className).toContain('max-md:hidden');
    });

    it('turns YouTube and Vimeo links into embeds and nothing else', () => {
        expect(videoEmbed('https://www.youtube.com/watch?v=aqz-KE-bpKQ')).toBe('https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ');
        expect(videoEmbed('https://vimeo.com/76979871')).toBe('https://player.vimeo.com/video/76979871?dnt=1');
        expect(videoEmbed('javascript:alert(1)')).toBeNull();
        expect(videoEmbed('https://evil.test/youtube.com/watch?v=abcdefghijk')).toBeNull();
    });

    it('in the builder preview, tells the editor which section and text was clicked', () => {
        const parent = { postMessage: vi.fn() };
        const original = Object.getOwnPropertyDescriptor(window, 'parent');
        Object.defineProperty(window, 'parent', { value: parent, configurable: true });
        try {
            render(<SiteSections editable live={{}} sections={[{ id: 'h1', type: 'hero', data: { heading: 'Click me', text: 'Sub' } }]} />);
            fireEvent.click(screen.getByRole('heading', { name: 'Click me' }));
            expect(parent.postMessage).toHaveBeenCalledWith({ source: 'soldly-builder', section: 'h1', field: 'heading' }, window.location.origin);
        } finally {
            if (original) Object.defineProperty(window, 'parent', original);
        }
    });

    it('shows a photo banner behind the headline (Sprint 30.7)', () => {
        const { container } = render(
            <SiteSections
                live={{}}
                sections={[
                    {
                        id: 'b1',
                        type: 'hero',
                        data: {
                            heading: 'Selling homes, made simple',
                            style: 'banner',
                            image: '/images/site-templates/modern-hero.jpg',
                            primary_label: 'Go',
                            primary_href: '/estimate',
                        },
                    },
                ]}
            />,
        );
        expect(screen.getByRole('heading', { level: 1, name: 'Selling homes, made simple' })).toBeInTheDocument();
        expect(container.querySelector('img')).toHaveAttribute('src', '/images/site-templates/modern-hero.jpg');
        expect(screen.getByRole('link', { name: 'Go' }).className).toContain('bg-white');
    });

    it('thanks the visitor by name and says what happens next (Sprint 54.4)', () => {
        render(<MessageSent name="Srini Rao" email="srini@example.com" message="Test" />);
        expect(screen.getByRole('status')).toHaveTextContent('Thank you, Srini. Your message is with Real Estate Geelong.');
        expect(screen.getByText(/reply to srini@example.com, usually within one business day/)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'See homes for sale' })).toHaveAttribute('href', '/properties');
        expect(screen.getByRole('link', { name: 'Need us sooner? Call 03 5221 0000' })).toHaveAttribute('href', 'tel:0352210000');
    });
});
