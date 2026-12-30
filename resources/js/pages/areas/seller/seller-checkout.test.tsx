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

import OrderResult, { nextSteps } from './order';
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
            { package: 'plus', addons: ['floor-plan'], promo_code: null, pay_with: 'card', success_fee_ok: false },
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

describe('After paying (Sprint 26.2)', () => {
    const order = {
        id: 'o1',
        status: 'paid',
        settled: true,
        items: [{ description: 'Plus package', total_cents: 129500 }],
        discount_cents: 0,
        total_cents: 129500,
        gst_cents: 11773,
        listing: '14 Gull Street, Seaview QLD 4561',
        listing_id: 'l1',
    };

    it('opens the tax invoice in a new tab so the order page stays open (Sprint 70.7)', () => {
        render(
            <OrderResult
                order={{ ...order, listing_status: 'pending_approval', listing_missing: null }}
                invoice={{ id: 'inv1', number: 'SOL-000001', title: 'Tax invoice' }}
            />,
        );
        const link = screen.getByRole('link', { name: /Download tax invoice SOL-000001/ });
        expect(link).toHaveAttribute('href', '/invoices/inv1/pdf');
        expect(link).toHaveAttribute('target', '_blank');
        expect(link).toHaveAttribute('rel', 'noopener noreferrer');
    });

    it('says a finished listing has gone to be checked', () => {
        render(<OrderResult order={{ ...order, listing_status: 'pending_approval', listing_missing: null }} invoice={null} />);

        expect(screen.getByText(/Your listing has gone to be checked/)).toBeInTheDocument();
        expect(screen.queryByText(/Finish your listing/)).not.toBeInTheDocument();
    });

    it('lists what is still missing and links to the studio when it stays a draft', () => {
        render(<OrderResult order={{ ...order, listing_status: 'draft', listing_missing: 'headline, photos' }} invoice={null} />);

        expect(screen.getByText('Finish your listing. Still to add: headline, photos.')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Finish your listing' })).toHaveAttribute('href', '/seller/listings/l1/edit');
        expect(nextSteps('active', null)).toEqual([
            'We have emailed your receipt and tax invoice.',
            'The extras in this order are added to your listing now.',
        ]);
    });

    it('tells a first-time buyer that paying sends a finished listing to be checked', () => {
        render(<ChoosePackage {...props} listing={{ ...props.listing, first: true }} />);

        expect(screen.getByText(/a finished listing goes straight to a licensed agent/)).toBeInTheDocument();
    });
});
