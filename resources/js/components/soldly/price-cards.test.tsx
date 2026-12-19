import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import { PackageCards, type SellerPackageData } from './price-cards';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: { gstPercent: 10 } }),
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
}));

const pkg = (over: Partial<SellerPackageData>): SellerPackageData =>
    ({
        slug: 'essentials',
        name: 'Essentials',
        price_cents: 69500,
        billing_note: 'Until sold',
        description: '',
        features: [],
        highlighted: false,
        ...over,
    }) as SellerPackageData;

describe('PackageCards (48.16)', () => {
    it('shows Soldly’s GST-inclusive price to the cent, the amount the seller is charged', () => {
        render(<PackageCards packages={[pkg({ plus_gst: true })]} startUrl="/start" />);
        expect(screen.getByText('$764.50')).toBeInTheDocument();
        expect(screen.queryByText('$765')).toBeNull();
    });

    it('uses the charge the server works out when it is given', () => {
        render(<PackageCards packages={[pkg({ plus_gst: true, charge_cents: 76450 })]} startUrl="/start" />);
        expect(screen.getByText('$764.50')).toBeInTheDocument();
    });

    it('keeps whole-dollar prices without cents', () => {
        render(<PackageCards packages={[pkg({ price_cents: 129500 })]} startUrl="/start" />);
        expect(screen.getByText('$1,295')).toBeInTheDocument();
    });
});
