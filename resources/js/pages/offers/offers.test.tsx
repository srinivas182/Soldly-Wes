import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
const routerPost = vi.fn();
const put = vi.fn();
let flash: Record<string, unknown> = { status: null };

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
        usePage: () => ({ url: '/seller/offers', props: { auth: { user: { name: 'Kate', email: 'k@x.test' } }, areas: [], errors: {}, flash } }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                setData: (k: keyof T | T, v?: unknown) => setState((d) => (typeof k === 'object' ? k : { ...d, [k]: v })),
                post: (...a: unknown[]) => post(...a, data),
                transform: vi.fn(),
                processing: false,
                errors: {},
            };
        },
    };
});

import OfferShow from '../offer/show';
import MakeOffer from '../storefront/make-offer';
import OffersPage from './index';

const conditions = { finance: 'Subject to finance', building_pest: 'Subject to building and pest inspection' };
const terms = {
    number: 1,
    price: 1250000,
    price_text: '$1,250,000',
    deposit: null,
    deposit_percent: 10,
    deposit_text: '10%',
    settlement_days: 42,
    conditions: [{ type: 'finance', days: 21, lender: 'Westpac' }],
    conditions_text: 'Subject to finance (21 days, Westpac)',
    inclusions: null,
    exclusions: null,
    buyer_names: ['Bea Buyer'],
    conveyancer: null,
    message: null,
    open_until: null,
    made_by: 'buyer',
    at: '2026-12-10T00:00:00Z',
};

describe('Make an offer', () => {
    it('sends the offer with its conditions after the notices are read', () => {
        render(
            <MakeOffer
                listing={{
                    address: '12 Harbour St, Manly',
                    url: '/property/12-harbour-st',
                    price: 'Offers over $1.2m',
                    sale_method: 'Private treaty',
                    photo: null,
                }}
                closed={null}
                notices={{
                    general: 'This is a written offer, not a contract.',
                    state: 'In NSW…',
                    transparency: 'Other buyers will not see your offer.',
                    sealed: null,
                    require_id: null,
                }}
                conditions={conditions}
                prefill={{ name: 'Bea Buyer', email: 'bea@buyer.test', phone: '0412345678' }}
            />,
        );
        expect(screen.getByLabelText('Your name')).toHaveValue('Bea Buyer');
        fireEvent.change(screen.getByLabelText('Offer price ($)'), { target: { value: '$1,250,000' } });
        expect(screen.getByLabelText('Offer price ($)')).toHaveValue('1250000');
        fireEvent.click(screen.getByRole('button', { name: /Add a condition/ }));
        expect(screen.getByLabelText('Condition 1')).toHaveValue('finance');
        fireEvent.change(screen.getByLabelText('6-digit code'), { target: { value: '123456' } });
        fireEvent.click(screen.getByLabelText(/I have read how offers work/));
        fireEvent.click(screen.getByRole('button', { name: 'Send my offer' }));
        expect(post).toHaveBeenLastCalledWith(
            '/property/12-harbour-st/offers',
            expect.objectContaining({ price: '1250000', code: '123456', understood: true, conditions: [{ type: 'finance', days: '21' }] }),
        );
    });

    it('explains why a listing is not taking offers', () => {
        render(
            <MakeOffer
                listing={{ address: '1 Elm St', url: '/property/1-elm-st', price: 'Auction', sale_method: 'Auction', photo: null }}
                closed="This home is going to auction and the seller is not taking offers before it."
                notices={{ general: '', state: null, transparency: '', sealed: null, require_id: null }}
                conditions={conditions}
                prefill={{ name: '', email: '', phone: '' }}
            />,
        );
        expect(screen.getByRole('status')).toHaveTextContent('going to auction');
        expect(screen.queryByRole('button', { name: 'Send my offer' })).not.toBeInTheDocument();
    });
});

describe('The buyer’s offer page', () => {
    it('confirms an entered offer, changes it and withdraws it', () => {
        vi.spyOn(window, 'confirm').mockReturnValue(true);
        const offer = {
            status: 'submitted',
            label: 'Waiting for the seller',
            awaiting: 'seller',
            open: true,
            needs_confirming: true,
            address: '12 Harbour St',
            listing_url: null,
            state_notice: null,
            current: terms,
            versions: [terms],
        };
        render(<OfferShow token={'t'.repeat(40)} offer={offer} conditions={conditions} />);
        expect(screen.getByText('$1,250,000')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Yes, this is my offer' }));
        expect(routerPost).toHaveBeenCalledWith(`/offers/${'t'.repeat(40)}/confirm`, {}, { preserveScroll: true });
        fireEvent.click(screen.getByRole('button', { name: 'Withdraw my offer' }));
        expect(routerPost).toHaveBeenCalledWith(`/offers/${'t'.repeat(40)}/withdraw`, {}, { preserveScroll: true });
        fireEvent.click(screen.getByRole('button', { name: 'Change my offer' }));
        fireEvent.change(screen.getByLabelText('Offer price ($)'), { target: { value: '1300000' } });
        fireEvent.click(screen.getByRole('button', { name: 'Send the new offer' }));
        expect(post).toHaveBeenLastCalledWith(`/offers/${'t'.repeat(40)}`, expect.anything(), expect.objectContaining({ price: '1300000' }));
    });
});

describe('Answering the seller', () => {
    it('accepts a counter-offer and confirms best and final', () => {
        vi.spyOn(window, 'confirm').mockReturnValue(true);
        const base = {
            status: 'countered',
            label: 'Countered: waiting for the buyer',
            awaiting: 'buyer',
            open: true,
            needs_confirming: false,
            address: '12 Harbour St',
            listing_url: null,
            state_notice: null,
            current: terms,
            versions: [terms],
        };
        const { unmount } = render(
            <OfferShow
                token={'u'.repeat(40)}
                offer={{ ...base, counter: true, standing: 'Your offer is currently the highest.' }}
                conditions={conditions}
            />,
        );
        expect(screen.getByText('Your offer is currently the highest.')).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Withdraw my offer' })).not.toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Accept these terms' }));
        expect(routerPost).toHaveBeenCalledWith(`/offers/${'u'.repeat(40)}/accept`, {}, { preserveScroll: true });
        unmount();
        render(
            <OfferShow
                token={'u'.repeat(40)}
                offer={{
                    ...base,
                    status: 'submitted',
                    awaiting: 'seller',
                    round: { deadline: '2026-12-12T06:00:00Z', confirmed: false, message: 'Include settlement' },
                }}
                conditions={conditions}
            />,
        );
        expect(screen.getByText('Include settlement')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'My offer stands' }));
        expect(routerPost).toHaveBeenCalledWith(`/offers/${'u'.repeat(40)}/final`, {}, { preserveScroll: true });
    });
});

describe('Buyer ID and finance', () => {
    it('verifies with a bank and adds a pre-approval letter', () => {
        const offer = {
            status: 'submitted',
            label: 'Waiting for you to verify your ID',
            awaiting: 'seller',
            open: true,
            held: true,
            needs_confirming: false,
            address: '12 Harbour St',
            listing_url: null,
            state_notice: null,
            current: terms,
            versions: [terms],
        };
        render(
            <OfferShow
                token={'v'.repeat(40)}
                offer={offer}
                conditions={conditions}
                identity={{ verified: null, banks: [{ id: 'bank-1', name: 'Example Bank', logo: null }], document: true }}
                id_required="offer"
                finance={[
                    {
                        id: 3,
                        kind: 'preapproval',
                        status: 'read',
                        badge: 'Pre-approval letter seen: Westpac. Not confirmed with the lender.',
                        name_matches: true,
                        file: true,
                    },
                ]}
            />,
        );
        expect(screen.getByText('Your offer goes to the seller as soon as your ID is verified.')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Verify with my bank' }));
        expect(post).toHaveBeenLastCalledWith(`/offers/${'v'.repeat(40)}/verify/bank`, { bank: 'bank-1' });
        expect(screen.getByText(/My bank is not listed/)).toBeInTheDocument();
        expect(screen.getByText('Pre-approval letter seen: Westpac. Not confirmed with the lender.')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Add document' })).toBeDisabled();
    });
});

describe('Offers page', () => {
    const listing = {
        id: 'l1',
        address: '12 Harbour St',
        status: 'Active',
        room: true,
        closed: null,
        sealed_until: null,
        count: 1,
        open_count: 1,
        settings: { accepting: true, pre_auction: false, closes_at: null, auction: false },
        offers: [
            {
                id: 1,
                buyer: 'Bea Buyer',
                status: 'submitted',
                label: 'Waiting for the seller',
                source: 'web',
                confirmed: true,
                mobile_verified: true,
                terms,
                at: terms.at,
            },
        ],
    };

    it('lists offers in the room and turns offers off', () => {
        flash = { status: null };
        render(<OffersPage area="seller" listings={[listing]} prefill={null} conditions={conditions} />);
        expect(screen.getByText('Bea Buyer')).toBeInTheDocument();
        expect(screen.getByText('Mobile verified')).toBeInTheDocument();
        fireEvent.click(screen.getByLabelText('Take online offers'));
        expect(put).toHaveBeenCalledWith(
            '/seller/listings/l1/offer-settings',
            { accepting: false, pre_auction: false, closes_at: '' },
            { preserveScroll: true },
        );
    });

    it('shows the upgrade prompt without the room and records a phone offer', () => {
        render(
            <OffersPage
                area="seller"
                listings={[{ ...listing, room: false, offers: [] }]}
                prefill={{ listing: 'l1', name: 'Cal', email: 'cal@x.test', phone: '' }}
                conditions={conditions}
            />,
        );
        expect(screen.getByText(/Upgrade to Plus/)).toBeInTheDocument();
        expect(screen.getByLabelText("Buyer's name")).toHaveValue('Cal');
        fireEvent.change(screen.getByLabelText('Offer price ($)'), { target: { value: '1200000' } });
        fireEvent.click(screen.getByRole('button', { name: 'Record the offer' }));
        expect(post).toHaveBeenLastCalledWith(
            '/seller/offers',
            expect.anything(),
            expect.objectContaining({ listing: 'l1', name: 'Cal', price: '1200000' }),
        );
    });
});
