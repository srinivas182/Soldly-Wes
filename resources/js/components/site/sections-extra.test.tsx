import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const get = vi.fn();
vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    router: { get: (...a: unknown[]) => get(...a), post: vi.fn() },
}));

import { lookStyle } from './looks';
import { SiteSections } from './sections';

const home = (id: number, example = false) => ({
    id: String(id),
    url: example ? '#' : `/properties/home-${id}`,
    address: `${id} Harbour Street, Newtown`,
    headline: 'Sunny family home',
    price: '$1,200,000',
    status_label: 'For sale',
    photo: '/images/site-templates/library/house-garden.jpg',
    beds: 3,
    baths: 2,
    cars: 1,
    suburb: 'Newtown',
    status: 'for_sale',
    type: 'house',
    land: null,
    photo_altered: false,
    example,
});

describe('Template sections (Sprint 30.7b)', () => {
    it('searches homes from the hero', () => {
        render(
            <SiteSections
                live={{}}
                sections={[{ id: 'h', type: 'hero', data: { heading: 'Find your home', style: 'banner', show_search: true } }]}
            />,
        );
        fireEvent.click(screen.getByRole('radio', { name: 'rent' }));
        fireEvent.change(screen.getByLabelText('Suburb or postcode'), { target: { value: 'Newtown' } });
        fireEvent.click(screen.getByRole('button', { name: 'Search' }));
        expect(get).toHaveBeenCalledWith('/properties', { type: 'rent', suburb: 'Newtown' });
    });

    it('shows only real numbers', () => {
        render(
            <SiteSections
                live={{ numbers: { for_sale: 12, sold: 40, median_days: null, rating: 4.8, reviews: 31 } }}
                sections={[{ id: 'n', type: 'numbers', data: { style: 'band' } }]}
            />,
        );
        expect(screen.getByText('12')).toBeInTheDocument();
        expect(screen.getByText('4.8★')).toBeInTheDocument();
        expect(screen.queryByText('Typical days on market')).not.toBeInTheDocument();
    });

    it('marks example homes and does not link them', () => {
        render(
            <SiteSections
                live={{ listings: [home(1, true)], examples: true }}
                sections={[{ id: 'l', type: 'listings', data: { heading: 'Latest homes' } }]}
            />,
        );
        expect(screen.getByText(/Example homes, shown in this preview only/)).toBeInTheDocument();
        expect(screen.queryByRole('link', { name: /Harbour Street/ })).not.toBeInTheDocument();
    });

    it('links real homes and features the first one', () => {
        render(
            <SiteSections
                live={{ listings: [home(7)] }}
                sections={[
                    { id: 'l', type: 'listings', data: { heading: 'Latest homes' } },
                    { id: 'f', type: 'featured_listing', data: { heading: 'Featured home' } },
                ]}
            />,
        );
        expect(screen.getByRole('link', { name: /7 Harbour Street/ })).toHaveAttribute('href', '/properties/home-7');
        expect(screen.getByRole('link', { name: 'View this home' })).toHaveAttribute('href', '/properties/home-7');
    });

    it('renders photo sections and starts an appraisal', () => {
        render(
            <SiteSections
                live={{}}
                sections={[
                    { id: 'g', type: 'gallery', data: { heading: 'Our homes', items: [{ image: '/a.jpg', caption: 'Kitchen' }] } },
                    {
                        id: 'c',
                        type: 'image_cards',
                        data: { heading: 'How we help', items: [{ title: 'Selling', text: 'Sell well', href: '/selling', image: '/b.jpg' }] },
                    },
                    {
                        id: 'b',
                        type: 'image_band',
                        data: { heading: 'Ready to move?', button_label: 'Talk to us', button_href: '/get-in-touch', image: '/c.jpg' },
                    },
                    { id: 'a', type: 'appraisal_split', data: { heading: 'What is your home worth?', items: [{ text: 'No obligation' }] } },
                ]}
            />,
        );
        expect(screen.getByAltText('Kitchen')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Selling/ })).toHaveAttribute('href', '/selling');
        expect(screen.getByRole('link', { name: 'Talk to us' })).toHaveAttribute('href', '/get-in-touch');
        fireEvent.change(screen.getByLabelText('Your address'), { target: { value: '1 Main St' } });
        fireEvent.click(screen.getByRole('button', { name: 'Get my estimate' }));
        expect(get).toHaveBeenCalledWith('/estimate', { address: '1 Main St' });
    });

    it('moves between spotlight reviews', () => {
        render(
            <SiteSections
                live={{
                    testimonials: [
                        { name: 'Ann', role: 'Seller', rating: 5, text: 'Wonderful' },
                        { name: 'Bob', role: 'Buyer', rating: 4, text: 'Very good' },
                    ],
                }}
                sections={[{ id: 't', type: 'testimonials', data: { heading: 'Reviews', style: 'spotlight' } }]}
            />,
        );
        expect(screen.getByText('"Wonderful"')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Review 2' }));
        expect(screen.getByText('"Very good"')).toBeInTheDocument();
    });

    it('turns a look into page styles', () => {
        expect(lookStyle('prestige')['--look-radius' as never]).toBeTruthy();
        expect(lookStyle('prestige')['--site-heading' as never]).toBeTruthy();
        expect(lookStyle('')['--site-heading' as never]).toBeUndefined();
    });
});
