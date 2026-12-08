import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const { router } = vi.hoisted(() => ({ router: { post: vi.fn(), reload: vi.fn() } }));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...props }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    router,
    usePage: () => ({
        url: '/seller',
        props: { auth: { user: { name: 'Kate', email: 'kate@example.com' } }, currentAgency: null, areas: [], errors: {}, flash: { status: null } },
    }),
}));

import ChoosePackage from './package';

const pkg = (slug: string, name: string, cents: number, highlighted = false) => ({
    slug,
    name,
    summary: `${name} summary`,
    price_cents: cents,
    billing_note: 'Until sold',
    features: [`${name} feature`],
    highlighted,
});

const props = {
    listing: { id: 'l1', address: '12 Harbour St, Manly' },
    packages: [pkg('free', 'Free', 0), pkg('essentials', 'Essentials', 69500), pkg('plus', 'Plus', 129500, true)],
    addons: [pkg('floor-plan', 'Floor plan', 14900), pkg('signboard', 'Signboard', 19900)],
    current: null,
    boughtAddons: [],
    seller: null,
    canPay: true,
    cancelled: false,
};

describe('Choose a package', () => {
    it('starts on the most popular package and adds add-ons to the total', () => {
        render(<ChoosePackage {...props} />);

        expect(screen.getByText(/Total \$1,295\.00/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('checkbox', { name: /Floor plan/ }));
        expect(screen.getByText(/Total \$1,444\.00/)).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: 'Pay securely' }));
        expect(router.post).toHaveBeenCalledWith(
            '/seller/listings/l1/checkout',
            { package: 'plus', addons: ['floor-plan'], promo_code: null },
            expect.anything(),
        );
    });

    it('offers only bigger packages as upgrades, priced at the difference, and marks add-ons already bought', () => {
        render(<ChoosePackage {...props} current={{ slug: 'essentials', name: 'Essentials', price_cents: 69500 }} boughtAddons={['signboard']} />);

        expect(screen.queryByRole('radio', { name: /Free/ })).not.toBeInTheDocument();
        expect(screen.getByText('$600.00')).toBeInTheDocument();
        expect(screen.getByRole('checkbox', { name: /Signboard/ })).toBeDisabled();
        expect(screen.getByText(/already yours/)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Confirm' })).toBeDisabled(); // nothing chosen yet
    });

    it('says when an agency is not taking payments yet', () => {
        render(<ChoosePackage {...props} seller="Harbour Private Sale" canPay={false} />);

        expect(screen.getByText('Harbour Private Sale is not taking card payments yet.')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Pay securely' })).toBeDisabled();
    });
});
