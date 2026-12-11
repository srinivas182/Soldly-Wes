import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    router: { get: vi.fn() },
}));

import { RichText, SiteSections } from './sections';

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
});
