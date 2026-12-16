import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const { router } = vi.hoisted(() => ({ router: { post: vi.fn(), reload: vi.fn() } }));

vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
    router,
    usePage: () => ({ url: '/seller', props: { errors: {}, flash: { status: null } } }),
}));

import OrderResult from './order';
import ChoosePackage from './package';

describe('Success fees (Sprint 15C.4)', () => {
    it('asks the seller to agree to the fee before paying', () => {
        render(
            <ChoosePackage
                listing={{ id: 'l1', address: '7 Elm Court, Seaview' }}
                packages={[
                    {
                        slug: 'helping-hand',
                        name: 'Helping Hand',
                        summary: 'x',
                        price_cents: 99500,
                        billing_note: 'Until sold',
                        features: ['A'],
                        highlighted: true,
                        success_fee: '1.5% of the sale price when your home sells (up to $10,000)',
                    },
                ]}
                addons={[]}
                current={null}
                boughtAddons={[]}
                seller="Real Estate Geelong"
                canPay
                cancelled={false}
            />,
        );
        const pay = screen.getByRole('button', { name: 'Pay securely' });
        expect(pay).toBeDisabled();
        fireEvent.click(screen.getByRole('checkbox', { name: /I agree to the success fee: 1\.5% of the sale price/ }));
        expect(pay).toBeEnabled();
        fireEvent.click(pay);
        expect(router.post).toHaveBeenCalledWith(
            '/seller/listings/l1/checkout',
            expect.objectContaining({ success_fee_ok: true }),
            expect.anything(),
        );
    });

    it('lets the seller pay a fee that is due, and says when it was waived', () => {
        const order = {
            id: 'o1',
            kind: 'success_fee',
            status: 'pending',
            settled: false,
            items: [{ description: 'Success fee: Helping Hand (7 Elm Court)', total_cents: 900000 }],
            discount_cents: 0,
            total_cents: 900000,
            gst_cents: 81818,
            listing: '7 Elm Court, Seaview',
            listing_id: 'L1',
        };
        const { unmount } = render(<OrderResult order={order} invoice={null} />);
        expect(screen.getByRole('heading', { name: 'Your success fee' })).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Pay $9,000.00' }));
        expect(router.post).toHaveBeenCalledWith('/seller/orders/o1/pay');
        expect(router.reload).not.toHaveBeenCalled();
        unmount();

        render(<OrderResult order={{ ...order, status: 'cancelled' }} invoice={null} />);
        expect(screen.getByText('The agency waived this success fee. There is nothing to pay.')).toBeInTheDocument();
    });
});
