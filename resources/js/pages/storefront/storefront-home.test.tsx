import { fireEvent, render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import { savings } from '@/components/soldly/savings-calculator';

const page = {
    props: {
        auth: { user: null },
        flash: { status: null },
        storefront: {
            id: 1,
            name: 'SoldSolo Homes',
            tagline: 'Sell your home yourself. Never sell it alone.' as string | null,
            logo_url: null,
            primary_color: '#1F5C4A',
            is_house: true,
            agency_name: null as string | null,
        },
    },
};

const get = vi.fn();

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...props }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    usePage: () => page,
    router: { get: (...args: unknown[]) => get(...args) },
}));

import StorefrontHome, { type SellerPackage } from './home';

const pkg = (slug: string, name: string, cents: number, highlighted = false): SellerPackage => ({
    slug,
    name,
    summary: `${name} summary`,
    price_cents: cents,
    billing_note: 'Until sold',
    features: [`${name} feature`],
    highlighted,
});

const props = {
    packages: [pkg('free', 'Free', 0), pkg('essentials', 'Essentials', 69500), pkg('plus', 'Plus', 129500, true)],
    savings: { commission_rate: 0.025, default_price: 850000, package_name: 'Plus', package_price_cents: 129500 },
    partners: [],
    startUrl: '/register',
    faqs: [{ question: 'Can I sell my home without a real estate agent in Australia?', answer: 'Yes. Owners can sell their own home.' }],
};

describe('savings maths', () => {
    it('subtracts the package price from the commission and never goes below zero', () => {
        expect(savings(850000, 0.025, 129500)).toEqual({ commission: 21250, keep: 19955 });
        expect(savings(200000, 0.005, 299500)).toEqual({ commission: 1000, keep: 0 });
    });
});

describe('Storefront home page', () => {
    it('leads with the address and sends it to the start page', () => {
        render(<StorefrontHome {...props} />);

        expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent('Sell your home yourself. Never sell it alone.');
        fireEvent.change(screen.getByLabelText('Your property address'), { target: { value: ' 7 Elm Court, Seaview ' } });
        fireEvent.click(screen.getByRole('button', { name: "See what it's worth" }));
        expect(get).toHaveBeenCalledWith('/register', { address: '7 Elm Court, Seaview' });
    });

    it('updates the savings as the price changes', () => {
        render(<StorefrontHome {...props} />);

        expect(screen.getByText('$19,955')).toBeInTheDocument();
        fireEvent.change(screen.getByLabelText(/Expected sale price/), { target: { value: '1000000' } });
        expect(screen.getByText('$25,000')).toBeInTheDocument();
        expect(screen.getByText('$23,705')).toBeInTheDocument();
        expect(screen.getByText(/our Plus package \(\$1,295\)/)).toBeInTheDocument();
    });

    it('shows the packages with clear calls to action', () => {
        render(<StorefrontHome {...props} />);
        const pricing = screen.getByRole('heading', { name: 'Simple pricing. No commission.' }).closest('section')!;

        expect(within(pricing).getByText('$695')).toBeInTheDocument();
        expect(within(pricing).getByRole('link', { name: 'Start free' })).toHaveAttribute('href', '/register');
        expect(within(pricing).getByRole('link', { name: 'Start with Plus' })).toBeInTheDocument();
    });

    it('labels illustrations as examples and shows no ratings', () => {
        const { container } = render(<StorefrontHome {...props} />);

        expect(screen.getAllByText('Example')).toHaveLength(2);
        expect(container.textContent).not.toMatch(/rating|reviews|★/i);
        expect(screen.getByRole('heading', { name: 'Can I sell my home without a real estate agent in Australia?' })).toBeInTheDocument();
    });

    it('lists real partner agencies when there are enough', () => {
        render(<StorefrontHome {...props} partners={[{ name: 'Alpha Realty', url: 'http://alpha.example/' }]} />);

        expect(screen.getByRole('link', { name: 'Visit their private sale service' })).toHaveAttribute('href', 'http://alpha.example/');
        expect(screen.getAllByText('Example')).toHaveLength(1);
    });

    it('shows real Get Help agencies and their prices instead of the example card', () => {
        const helper = {
            id: 7,
            slug: 'harbour-realty',
            name: 'Harbour Realty',
            logo: null,
            licence: 'VIC 012345',
            rating: 4.8,
            reviews: 23,
            jobs: 40,
            response: 'an hour',
            new: false,
            agents: [],
            prices: [{ task: 'host_open_home', label: 'Host an open home', price: '$220' }],
        };
        render(<StorefrontHome {...props} helpers={[helper]} />);

        expect(screen.getByText('Harbour Realty')).toBeInTheDocument();
        expect(screen.getByText('$220')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'See Harbour Realty' })).toHaveAttribute('href', '/local-agents/harbour-realty');
        expect(screen.getAllByText('Example')).toHaveLength(1);
    });

    it('speaks for the agency on an agency storefront and hides pricing without packages', () => {
        page.props.storefront = {
            ...page.props.storefront,
            name: 'Northbank Private Sale',
            is_house: false,
            agency_name: 'Northbank Property',
            tagline: null,
        };
        render(<StorefrontHome {...props} packages={[]} />);

        expect(screen.getByRole('heading', { name: 'Help when you want it, from Northbank Property' })).toBeInTheDocument();
        expect(screen.queryByRole('heading', { name: 'Simple pricing. No commission.' })).toBeNull();
        expect(screen.getByText(/Powered by SoldSolo/)).toBeInTheDocument();
    });
});
