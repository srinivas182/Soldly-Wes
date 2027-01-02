import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
const routerPost = vi.fn();
let data = { agree: false };
vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
    router: { post: (...args: unknown[]) => routerPost(...args) },
    useForm: () => ({
        data,
        setData: (k: string, v: boolean) => {
            data = { ...data, [k]: v };
        },
        post: (...args: unknown[]) => post(...args),
        processing: false,
        errors: {},
    }),
}));

import { PrivateNumber, type PrivateNumberData } from './private-number';

const base: PrivateNumberData = {
    consented: false,
    notice_url: 'https://soldsolo.test/privacy#private-numbers',
    number: null,
    texts: false,
    has_mobile: true,
    minutes_limit: 60,
    texts_limit: 100,
};

describe('PrivateNumber (Sprint 71.5)', () => {
    it('asks for agreement to the Privacy Notice first', () => {
        render(<PrivateNumber listingId="l1" data={base} />);
        expect(screen.getByText('Your own mobile is never shown to buyers. They call and text your private number instead.')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Privacy Notice/ })).toHaveAttribute('href', base.notice_url);
        expect(screen.getByText(/60 minutes and 100 texts a month/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('checkbox'));
        fireEvent.click(screen.getByRole('button', { name: 'Agree and set up my number' }));
        expect(post).toHaveBeenCalledWith('/seller/listings/l1/privacy-consent', { preserveScroll: true });
    });

    it('asks for a mobile number when there is none', () => {
        render(<PrivateNumber listingId="l1" data={{ ...base, has_mobile: false }} />);
        expect(screen.getByRole('link', { name: 'Settings' })).toHaveAttribute('href', '/settings/profile');
    });

    it('shows the number, how calls and texts work, and the demo try button', () => {
        render(<PrivateNumber listingId="l1" data={{ ...base, consented: true, number: '0491 570 156', texts: true, can_try: true }} />);
        expect(screen.getByText('0491 570 156')).toBeInTheDocument();
        expect(screen.getByText(/press 1 to take the call/)).toBeInTheDocument();
        expect(screen.getByText(/Buyer texts arrive in your inbox, and we tell you by email. Reply there/)).toBeInTheDocument();
        // Sprint 73.2: texts on the seller's mobile too, if they choose.
        fireEvent.click(screen.getByLabelText(/Also send buyer texts to my mobile/));
        expect(routerPost).toHaveBeenCalledWith('/seller/listings/l1/private-number/forward', { on: true }, { preserveScroll: true });
        fireEvent.click(screen.getByRole('button', { name: 'Try it: a test buyer texts this number' }));
        expect(routerPost).toHaveBeenCalledWith('/seller/listings/l1/private-number/try', {}, { preserveScroll: true });
    });

    it('offers a number without a code as an add-on (Sprint 73.3)', () => {
        render(
            <PrivateNumber
                listingId="l1"
                data={{
                    ...base,
                    consented: true,
                    number: '0480 111 222, code 1234',
                    code: '1234',
                    texts: true,
                    own_number: { name: 'Your own phone number', price_cents: 2900, url: '/seller/listings/l1/package?addon=own-number' },
                }}
            />,
        );
        expect(screen.getByRole('link', { name: 'Your own phone number for $29.00' })).toHaveAttribute(
            'href',
            '/seller/listings/l1/package?addon=own-number',
        );
    });

    it('explains the code on the shared number, for calls and texts (Sprint 73.2)', () => {
        render(<PrivateNumber listingId="l1" data={{ ...base, consented: true, number: '0480 111 222, code 1234', code: '1234', texts: true }} />);
        expect(
            screen.getByText(
                'Buyers call this number and key in code 1234, or text it starting with 1234. A buyer who has called or texted before goes straight through.',
            ),
        ).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: /Try it/ })).not.toBeInTheDocument();
    });

    it('when agreed and live without a number, asks for a mobile and offers to set it up now (Sprint 71.8)', () => {
        render(<PrivateNumber listingId="l1" data={{ ...base, consented: true, live: true, has_mobile: false }} />);
        expect(screen.getByRole('link', { name: 'Settings' })).toHaveAttribute('href', '/settings/profile');
        fireEvent.click(screen.getByRole('button', { name: 'Set up my number now' }));
        expect(routerPost).toHaveBeenCalledWith('/seller/listings/l1/privacy-consent', { agree: true }, { preserveScroll: true });
    });

    it("shows this month's use and offers more near the limit (Sprint 71.11)", () => {
        render(
            <PrivateNumber
                listingId="l1"
                data={{
                    ...base,
                    consented: true,
                    number: '0491 570 156',
                    texts: true,
                    minutes_used: 55,
                    texts_used: 20,
                    top_up: {
                        name: 'More calls and texts',
                        price_cents: 1500,
                        minutes: 30,
                        texts: 50,
                        url: '/seller/listings/l1/package?addon=number-top-up',
                    },
                }}
            />,
        );
        expect(screen.getByText('This month: 55 of 60 minutes, 20 of 100 texts.')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Add 30 minutes and 50 texts for $15.00' })).toHaveAttribute(
            'href',
            '/seller/listings/l1/package?addon=number-top-up',
        );
    });
});
