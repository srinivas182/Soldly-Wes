import { render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';

import { PackagePanel } from './package-panel';

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...rest }: { href: string; children: ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
}));

describe('Your package on My sale (Sprint 75.2)', () => {
    it('shows what the package includes and upgrades at the difference, each opening the checkout with it picked', () => {
        render(
            <PackagePanel
                listingId="abc"
                address="15 Coral Street"
                data={{
                    current: { name: 'Essentials', included: ['Listed on realestate.com.au'] },
                    options: [
                        {
                            slug: 'plus',
                            name: 'Plus',
                            summary: 'More reach',
                            adds: ['Domain'],
                            pay_cents: 66000,
                            pay: '$660',
                            upgrade: true,
                            highlighted: true,
                        },
                    ],
                }}
            />,
        );
        expect(screen.getByText('Your package: Essentials')).toBeInTheDocument();
        expect(screen.getByText('Listed on realestate.com.au')).toBeInTheDocument();
        expect(screen.getByText('Want more? Upgrade and pay only the difference')).toBeInTheDocument();
        const upgrade = screen.getByRole('link', { name: /Upgrade to Plus for \$660, the difference only/ });
        expect(upgrade).toHaveAttribute('href', '/seller/listings/abc/package?package=plus');
        expect(upgrade).toHaveTextContent('Upgrade for $660');
    });

    it('asks a seller without a package to choose one', () => {
        render(
            <PackagePanel
                listingId="abc"
                address="15 Coral Street"
                data={{
                    current: null,
                    options: [
                        {
                            slug: 'essentials',
                            name: 'Essentials',
                            summary: null,
                            adds: [],
                            pay_cents: 76450,
                            pay: '$764.50',
                            upgrade: false,
                            highlighted: false,
                        },
                    ],
                }}
            />,
        );
        expect(screen.getByText('Choose a package to go live')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Choose Essentials for \$764.50/ })).toHaveAttribute(
            'href',
            '/seller/listings/abc/package?package=essentials',
        );
    });
});
