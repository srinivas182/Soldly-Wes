import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

let props: Record<string, unknown> = {};

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    usePage: () => ({ props }),
}));

import { PasswordInput } from '@/components/ui/password-input';

import { SiteFooter } from './site-footer';

const brand = {
    name: 'SoldSolo',
    tagline: 'Private sale, made professional.',
    abn: '12 345 678 901',
    email: 'hello@soldsolo.com.au',
    platformUrl: 'https://soldsolo.com.au',
    houseUrl: 'https://homes.soldsolo.com.au',
    developersUrl: 'https://developers.soldsolo.com.au',
    social: ['https://www.facebook.com/soldsolo', 'https://example.com/unknown'],
};

describe('Password box', () => {
    it('shows and hides the password with the eye button', () => {
        render(<PasswordInput aria-label="Password" defaultValue="secret-1" />);
        const input = screen.getByLabelText('Password') as HTMLInputElement;
        expect(input.type).toBe('password');

        fireEvent.click(screen.getByRole('button', { name: 'Show password' }));
        expect(input.type).toBe('text');
        expect(screen.getByRole('button', { name: 'Hide password' })).toHaveAttribute('aria-pressed', 'true');

        fireEvent.click(screen.getByRole('button', { name: 'Hide password' }));
        expect(input.type).toBe('password');
    });
});

describe('Site footer', () => {
    it('shows the brand, link columns, ABN and known social accounts on the platform site', () => {
        props = { brand, storefront: null };
        render(<SiteFooter />);

        expect(screen.getByText(/© \d{4} SoldSolo · ABN 12 345 678 901/)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'hello@soldsolo.com.au' })).toHaveAttribute('href', 'mailto:hello@soldsolo.com.au');
        expect(screen.getByRole('link', { name: 'Selling your home?' })).toHaveAttribute('href', '/sell'); // Sprint 52.1: agencies only
        expect(screen.queryByRole('link', { name: 'Free price estimate' })).not.toBeInTheDocument();
        // Sprint 52.2: the product, switching and company; no home search in the footer.
        expect(screen.getByRole('link', { name: 'Why SoldSolo' })).toHaveAttribute('href', '/features');
        expect(screen.getByRole('link', { name: 'Switch to SoldSolo' })).toHaveAttribute('href', '/move');
        expect(screen.getByRole('link', { name: 'Pricing' })).toHaveAttribute('href', '/pricing');
        expect(screen.queryByRole('link', { name: 'Buy' })).not.toBeInTheDocument();
        expect(screen.getByText('socialrealestate.ai is a separate business. SoldSolo is its marketing and listing partner.')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Privacy policy' })).toHaveAttribute('href', '/privacy');
        expect(screen.getByRole('link', { name: /Facebook/ })).toHaveAttribute('href', 'https://www.facebook.com/soldsolo');
        expect(screen.queryByRole('link', { name: /unknown/ })).not.toBeInTheDocument();
    });

    it('sends sellers and agency links on SoldSolo’s own storefront to the platform', () => {
        props = { brand, storefront: { is_house: true } };
        render(<SiteFooter notes={<p>Portal listings are published through a licensed partner agency.</p>} />);

        expect(screen.getByRole('link', { name: 'Selling your home?' })).toHaveAttribute('href', 'https://soldsolo.com.au/sell');
        expect(screen.getByRole('link', { name: 'Pricing' })).toHaveAttribute('href', 'https://soldsolo.com.au/pricing');
        expect(screen.getByRole('link', { name: 'Contact us' })).toHaveAttribute('href', '/contact-us');
        expect(screen.getByText(/licensed partner agency/)).toBeInTheDocument();
    });
});
