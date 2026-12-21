import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    router: { get: vi.fn(), post: vi.fn() },
}));

import { TeamGrid } from '@/components/soldly/team-grid';

import { SiteSections } from './sections';

const agent = {
    name: 'Sam Reid',
    first: 'Sam',
    title: 'Sales agent',
    agency: 'Northbank Property',
    photo: '/images/agents/man-blazer.jpg',
    phone: '0400 111 222',
    licence: null,
    areas: ['Seaview', 'Bayview'],
    languages: [],
    booking_url: '/agents/sam-reid/book',
    numbers: { for_sale: 6, sold: 38, median_days: 19, rating: 4.9, reviews: 47, examples: false },
};

describe('Agent templates (Sprint 51.8)', () => {
    it.each(['curve', 'split', 'editorial', 'dark', 'minimal', 'card'])('the %s design shows the photo, rating and ways to connect', (style) => {
        const { container } = render(
            <SiteSections
                live={{ agent }}
                sections={[{ id: 'p', type: 'agent_profile', data: { style, eyebrow: 'Meet Sam', text: 'Honest advice.', show_numbers: true } }]}
            />,
        );
        expect(screen.getByRole('heading', { level: 1, name: 'Sam Reid' })).toBeInTheDocument();
        expect(container.querySelector('img[src="/images/agents/man-blazer.jpg"]')).not.toBeNull();
        expect(screen.getByText('from 47 verified reviews')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Call Sam/ })).toHaveAttribute('href', 'tel:0400111222');
        expect(screen.getByRole('link', { name: /Email Sam/ })).toHaveAttribute('href', '#contact');
        expect(screen.getByRole('link', { name: /Book a time/ })).toHaveAttribute('href', '/agents/sam-reid/book');
        expect(screen.getByText('38')).toBeInTheDocument();
    });

    it('shows initials when there is no photo, and no rating or booking when there are none', () => {
        render(
            <SiteSections
                live={{ agent: { ...agent, photo: null, booking_url: null, phone: null, numbers: { ...agent.numbers, rating: null, reviews: 0 } } }}
                sections={[{ id: 'p', type: 'agent_profile', data: { style: 'curve', show_numbers: false } }]}
            />,
        );
        expect(screen.getByText('SR')).toBeInTheDocument();
        expect(screen.queryByText(/verified reviews/)).toBeNull();
        expect(screen.queryByRole('link', { name: /Book a time/ })).toBeNull();
        expect(screen.queryByRole('link', { name: /Call Sam/ })).toBeNull();
    });

    it('links each team member to their own website', () => {
        render(
            <TeamGrid
                team={[{ user_id: 1, name: 'Sam Reid', title: null, phone: null, licence: null, photo_url: null, site: '/agents/sam-reid' }]}
            />,
        );
        expect(screen.getByRole('link', { name: /See Sam’s profile/ })).toHaveAttribute('href', '/agents/sam-reid');
    });
});
