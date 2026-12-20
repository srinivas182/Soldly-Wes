import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const { router } = vi.hoisted(() => ({ router: { post: vi.fn(), put: vi.fn() } }));

vi.mock('@inertiajs/react', async (orig) => ({
    ...(await orig<typeof import('@inertiajs/react')>()),
    router,
    usePage: () => ({
        props: {
            auth: { user: { name: 'Sam' } },
            siteTheme: null,
            siteMenu: null,
            errors: {},
            flash: { status: null },
            brand: { name: 'SoldSolo', houseUrl: 'https://homes.soldsolo.com.au', mainPages: [] },
        },
    }),
    Head: () => null,
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
}));
vi.mock('@/components/soldly/site-footer', () => ({ SiteFooter: () => null }));

import PackageBuy from './package-buy';
import Packages from './packages';

const credit = {
    id: '01credit',
    address: '10 Bay Street, Manly NSW 2095',
    suburb: 'Manly',
    package: 'Plus',
    price_cents: 145000,
    includes_sre: true,
    status: 'available' as const,
    agent_bought: false,
    offered_to: null,
    offered_agency: null,
    answer_by: null,
    expires_at: '2027-12-13T00:00:00+10:00',
    listing_url: null,
};

describe('Packages bought for a property (Sprint 30.3)', () => {
    it('lets a seller list with the package or give it to an agent', () => {
        globalThis.fetch = vi.fn().mockResolvedValue({ ok: true, json: async () => ({ data: [] }) }) as unknown as typeof fetch;
        render(<Packages mine={[credit]} offered={[]} bought={false} canBuy />);

        expect(screen.getByText('10 Bay Street, Manly NSW 2095')).toBeInTheDocument();
        expect(screen.getByText(/includes SRE FlexSale/)).toBeInTheDocument();
        screen.getByRole('button', { name: 'List it myself' }).click();
        expect(router.post).toHaveBeenCalledWith('/packages/01credit/use', {}, expect.anything());
        fireEvent.click(screen.getByRole('button', { name: 'Give it to an agent' }));
        expect(screen.getByLabelText('Find an agent by name')).toBeInTheDocument();
    });

    it('lets an agent accept or decline a package a seller gave them', () => {
        render(
            <Packages
                mine={[]}
                offered={[{ ...credit, status: 'offered', seller: 'Sam Seller', agency: 'Harbour Realty', answer_by: '2026-12-20T00:00:00+10:00' }]}
                bought={false}
                canBuy
            />,
        );
        expect(screen.getByText(/Sam Seller has paid for the Plus package/)).toBeInTheDocument();
        screen.getByRole('button', { name: 'Accept and start the listing' }).click();
        expect(router.post).toHaveBeenCalledWith('/packages/01credit/accept', {}, expect.anything());
    });

    it('asks for the property first, then the package, and offers to buy for an agency', () => {
        render(
            <PackageBuy
                packages={[
                    {
                        slug: 'plus',
                        name: 'Plus',
                        summary: 'More',
                        price_cents: 145000,
                        billing_note: 'Until sold',
                        features: [],
                        highlighted: true,
                        includes_sre: true,
                        channels: ['website', 'rea', 'sre'],
                    },
                ]}
                chosen="plus"
                agencies={[{ id: 4, name: 'Harbour Realty' }]}
                cancelled={false}
            />,
        );
        expect(screen.getByRole('group', { name: '1. The property' })).toBeInTheDocument();
        expect(screen.getByText('Includes SRE FlexSale')).toBeInTheDocument();
        expect(screen.getByRole('option', { name: 'An agent at Harbour Realty, to launch a listing' })).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Pay $1,450' })).toBeEnabled();
    });

    it('shows what the seller paid, with GST and any promo code (Wes demo guide)', () => {
        globalThis.fetch = vi.fn().mockResolvedValue({ ok: true, json: async () => ({ data: [] }) }) as unknown as typeof fetch;
        render(<Packages mine={[{ ...credit, paid_cents: 154450 }]} offered={[]} bought={false} canBuy />);
        expect(screen.getByText(/Plus · \$1,544\.50 paid/)).toBeInTheDocument();
    });
});
