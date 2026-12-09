import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
const routerPost = vi.fn();
const put = vi.fn();
const formPut = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
            <a href={href} {...rest}>
                {children}
            </a>
        ),
        router: { get: vi.fn(), post: (...a: unknown[]) => routerPost(...a), put: (...a: unknown[]) => put(...a) },
        usePage: () => ({
            url: '/seller/offers/x',
            props: { auth: { user: { name: 'Kate', email: 'k@x.test' } }, areas: [], errors: {}, flash: { status: null } },
        }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                setData: (k: keyof T, v: unknown) => setState((d) => ({ ...d, [k]: v })),
                post: (...a: unknown[]) => post(...a, data),
                put: (...a: unknown[]) => formPut(...a, data),
                reset: vi.fn(),
                processing: false,
                errors: {},
            };
        },
    };
});

import VendorOffers from '../offer/vendor';
import OfferRoom, { type RoomProps, timeLeft } from './room';

const terms = (price: number, conditions: { type: string; days?: number }[] = []) => ({
    number: 1,
    price,
    price_text: `$${price.toLocaleString('en-AU')}`,
    deposit: null,
    deposit_percent: null,
    deposit_text: null,
    settlement_days: 30,
    conditions,
    conditions_text: conditions.length ? 'Subject to finance (21 days)' : 'No conditions',
    inclusions: null,
    exclusions: null,
    buyer_names: [],
    conveyancer: null,
    message: null,
    open_until: null,
    made_by: 'buyer',
    at: '2026-12-10T00:00:00Z',
});

const offer = (id: number, buyer: string, price: number, conditions: { type: string; days?: number }[] = []) => ({
    id,
    buyer,
    status: 'submitted',
    label: 'Waiting for the seller',
    awaiting: 'seller',
    open: true,
    deferred: false,
    source: 'web',
    confirmed: true,
    mobile_verified: true,
    visits: 2,
    final_confirmed: false,
    in_round: false,
    conditions_count: conditions.length,
    terms: terms(price, conditions),
    history: [],
    at: `2026-12-1${id}T00:00:00Z`,
});

const props: RoomProps = {
    area: 'seller',
    listing: {
        id: 'l1',
        address: '12 Harbour St',
        state: 'VIC',
        status: 'Active',
        price_display: '$900,000',
        price_min: 900000,
        price_max: null,
        agency: false,
        auction: false,
    },
    sealed_until: null,
    summary: '2 open offers. Highest: $1,250,000.',
    offers: [offer(1, 'Cal Buyer', 1210000), offer(2, 'Bea Buyer', 1250000, [{ type: 'finance', days: 21 }])],
    round: null,
    settings: {
        transparency: 'hidden',
        notify_earlier: true,
        notify_required: false,
        vendor: null,
        price_update: { price: 960000, due_at: '2026-12-11T12:59:00Z', required: false },
    },
    transparency_options: { hidden: 'Hidden', rank: 'Rank only', highest: 'Show the highest' },
    conditions: { finance: 'Subject to finance' },
};

describe('Offers room', () => {
    it('sorts offers, shows what was checked and answers them', () => {
        vi.spyOn(window, 'confirm').mockReturnValue(true);
        render(<OfferRoom {...props} />);
        expect(screen.getByLabelText('Summary')).toHaveTextContent('2 open offers');
        const cards = screen.getAllByRole('listitem').filter((li) => li.textContent?.includes('Buyer'));
        expect(cards[0]).toHaveTextContent('Bea Buyer');
        fireEvent.change(screen.getByLabelText('Sort by'), { target: { value: 'conditions' } });
        expect(screen.getAllByRole('listitem').filter((li) => li.textContent?.includes('Buyer'))[0]).toHaveTextContent('Cal Buyer');
        expect(screen.getAllByText('Inspected 2 times')).toHaveLength(2);

        fireEvent.click(screen.getAllByRole('button', { name: 'Accept' })[0]);
        expect(routerPost).toHaveBeenCalledWith('/seller/offer-responses/1', { action: 'accept' }, { preserveScroll: true });

        fireEvent.click(screen.getAllByRole('button', { name: 'Counter' })[0]);
        fireEvent.change(screen.getByLabelText('Offer price ($)'), { target: { value: '1300000' } });
        fireEvent.click(screen.getByRole('button', { name: 'Send counter-offer' }));
        expect(post).toHaveBeenLastCalledWith('/seller/offer-counters/1', expect.anything(), expect.objectContaining({ price: '1300000' }));
    });

    it('runs best and final, changes what buyers see and raises the Victorian price', () => {
        render(<OfferRoom {...props} />);
        fireEvent.change(screen.getByLabelText('Deadline'), { target: { value: '2026-12-12T17:00' } });
        fireEvent.click(screen.getByRole('button', { name: 'Ask for best and final' }));
        expect(post).toHaveBeenLastCalledWith(
            '/seller/offers/l1/round',
            expect.anything(),
            expect.objectContaining({ deadline: '2026-12-12T17:00', sealed: true }),
        );

        fireEvent.click(screen.getByLabelText('Rank only'));
        expect(put).toHaveBeenCalledWith('/seller/offers/l1/room-settings', { transparency: 'rank', notify_earlier: true }, { preserveScroll: true });

        expect(screen.getByText(/Price update recommended/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Update the price' }));
        expect(formPut).toHaveBeenLastCalledWith('/seller/offers/l1/price', expect.anything(), expect.objectContaining({ price_min: '960000' }));
        expect(screen.queryByText('Vendor access')).not.toBeInTheDocument();
    });

    it('gives agencies vendor access', () => {
        render(<OfferRoom {...props} area="agency" listing={{ ...props.listing, agency: true, auction: true }} />);
        fireEvent.change(screen.getByLabelText("Vendor's name"), { target: { value: 'Vic Vendor' } });
        fireEvent.change(screen.getByLabelText("Vendor's email"), { target: { value: 'vic@vendor.test' } });
        fireEvent.click(screen.getByLabelText('The vendor answers offers themselves'));
        fireEvent.click(screen.getByRole('button', { name: 'Save and send the vendor their link' }));
        expect(formPut).toHaveBeenLastCalledWith(
            '/agency/offers/l1/vendor',
            expect.anything(),
            expect.objectContaining({ name: 'Vic Vendor', mode: 'vendor_responds' }),
        );
    });
});

describe('Offer countdown', () => {
    it('says how long an offer stays open', () => {
        const now = Date.parse('2026-12-10T00:00:00Z');
        expect(timeLeft('2026-12-10T00:30:00Z', now)).toBe('Open for 30 more minutes');
        expect(timeLeft('2026-12-10T05:00:00Z', now)).toBe('Open for 5 more hours');
        expect(timeLeft('2026-12-14T00:00:00Z', now)).toBe('Open for 4 more days');
        expect(timeLeft('2026-12-09T00:00:00Z', now)).toBe('Expired');
    });
});

describe('Vendor offers page', () => {
    it('lets the vendor answer only when the agency allows it', () => {
        vi.spyOn(window, 'confirm').mockReturnValue(true);
        const vendorOffer = {
            id: 4,
            buyer: 'Bea',
            label: 'Waiting for the seller',
            awaiting_seller: true,
            terms: terms(1000000),
            at: '2026-12-10T00:00:00Z',
        };
        const { unmount } = render(
            <VendorOffers
                token="t"
                address="12 Harbour St"
                responds={false}
                sealed_until={null}
                summary={null}
                instructions={['You asked not to be told about offers below $800,000.']}
                offers={[vendorOffer]}
                conditions={{}}
            />,
        );
        expect(screen.getByText(/below \$800,000/)).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Accept' })).not.toBeInTheDocument();
        unmount();
        render(
            <VendorOffers
                token="t"
                address="12 Harbour St"
                responds
                sealed_until={null}
                summary={null}
                instructions={null}
                offers={[vendorOffer]}
                conditions={{}}
            />,
        );
        fireEvent.click(screen.getByRole('button', { name: 'Accept' }));
        expect(routerPost).toHaveBeenCalledWith('/vendor-offers/t/offers/4', { action: 'accept' }, { preserveScroll: true });
    });
});
