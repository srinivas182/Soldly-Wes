import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
const put = vi.fn();
const routerPut = vi.fn();
const routerDelete = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
            <a href={href} {...rest}>
                {children}
            </a>
        ),
        router: { put: (...a: unknown[]) => routerPut(...a), delete: (...a: unknown[]) => routerDelete(...a) },
        usePage: () => ({
            url: '/seller/listings/x/legal',
            props: { auth: { user: { name: 'Kate', email: 'k@x.test' } }, areas: [], errors: {}, flash: { status: null } },
        }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                transform: vi.fn(),
                data,
                setData: (k: keyof T, v: unknown) => setState((d) => ({ ...d, [k]: v })),
                post: (...a: unknown[]) => post(...a, data),
                put: (...a: unknown[]) => put(...a, data),
                reset: vi.fn(),
                processing: false,
                errors: {},
            };
        },
    };
});

import Legal, { type LegalItem, type LegalProps } from './legal';

const item = (over: Partial<LegalItem>): LegalItem => ({
    id: 1,
    rule: 'nsw_contract',
    label: 'Contract for sale, with the prescribed documents',
    about: 'The contract must be ready before you advertise.',
    who: 'Your conveyancer or solicitor',
    when: 'before_marketing',
    when_label: 'Before the property is advertised',
    consequence: 'The buyer may cancel within 14 days of exchange.',
    gate: 'live',
    document: true,
    kind: 'contract',
    optional: false,
    link: null,
    source: 'Conveyancing Act 1919 s52A',
    checked: '2026-12-09',
    status: 'todo',
    status_label: 'To do',
    reason: null,
    problem: 'not uploaded',
    document_id: null,
    document_title: null,
    overridden: null,
    can_override: false,
    ...over,
});

const props = (over: Partial<LegalProps> = {}): LegalProps => ({
    area: 'seller',
    base: '/seller/listings/x/legal',
    listing: {
        id: 'x',
        address: '12 Harbour St, Manly NSW 2095',
        state: 'NSW',
        status: 'Draft',
        live: false,
        agency: false,
        studio: '/seller/listings/x/edit',
    },
    items: [
        item({
            id: 3,
            rule: 'clearance_certificate',
            label: 'ATO clearance certificate',
            when: 'at_listing',
            gate: null,
            link: 'https://www.ato.gov.au/clearancecertificate',
        }),
        item({}),
        item({ id: 2, rule: 'nsw_pool', label: 'Swimming pool certificate', optional: true }),
    ],
    summary: { done: 0, total: 3, blocking_live: 2, blocking_signing: 0 },
    blocking: {
        live: [
            { rule: 'nsw_contract', label: 'Contract for sale, with the prescribed documents', problem: 'not uploaded' },
            { rule: 'nsw_pool', label: 'Swimming pool certificate', problem: 'not uploaded' },
        ],
        signing: [],
    },
    when: {
        at_listing: 'Start now',
        before_marketing: 'Before the property is advertised',
        before_signing: 'Before a buyer signs',
        before_settlement: 'Before settlement',
    },
    kinds: { contract: 'Contract of sale', other: 'Other' },
    documents: [
        {
            id: 9,
            kind: 'contract',
            kind_label: 'Contract of sale',
            title: 'Contract of sale',
            sharing: 'private',
            versions: [
                {
                    id: 21,
                    version: 1,
                    name: 'contract.pdf',
                    size: 20480,
                    sha256: 'abcdef0123456789',
                    issued_on: null,
                    by: 'Kate',
                    role: 'seller',
                    scanned: true,
                    at: '2026-12-09T00:00:00Z',
                },
            ],
        },
    ],
    maxKb: 20480,
    sharingOptions: { private: 'Only you', on_request: 'Buyers who ask (you approve)', buyers: 'Every buyer who asks or makes an offer' },
    buyers: [
        {
            id: 4,
            name: 'Bea Buyer',
            mobile: '•••• 678',
            email: 'bea@x.test',
            url: 'https://soldly.test/disclosure/x',
            revoked: false,
            first_opened_at: '2026-12-09T01:00:00Z',
            shares: [
                {
                    id: 1,
                    title: 'Contract of sale',
                    version: 1,
                    given_at: '2026-12-09T00:00:00Z',
                    opened_at: null,
                    downloaded_at: null,
                    acknowledged_at: null,
                    superseded: true,
                },
                {
                    id: 2,
                    title: 'Contract of sale',
                    version: 2,
                    given_at: '2026-12-09T02:00:00Z',
                    opened_at: '2026-12-09T03:00:00Z',
                    downloaded_at: null,
                    acknowledged_at: '2026-12-09T03:05:00Z',
                    superseded: false,
                },
            ],
        },
    ],
    candidates: [
        { id: 7, name: 'Bea Buyer', has_mobile: true },
        { id: 8, name: 'Cal Buyer', has_mobile: false },
    ],
    requests: [{ id: 8, name: 'Cal Buyer', has_mobile: false }],
    ...over,
});

describe('Legal and documents', () => {
    it('groups the checklist by when it is due and shows what holds the listing back', () => {
        render(<Legal {...props()} />);

        expect(screen.getByRole('heading', { name: 'Start now' })).toBeInTheDocument();
        expect(screen.getByRole('heading', { name: 'Before the property is advertised' })).toBeInTheDocument();
        expect(screen.getByText('0 of 3 done')).toBeInTheDocument();
        expect(screen.getByText('Needed before this listing can go live.')).toBeInTheDocument();
        expect(screen.getByText('Buyers can be sent the contract to sign.')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Apply online/ })).toHaveAttribute('href', 'https://www.ato.gov.au/clearancecertificate');
        expect(screen.getByRole('link', { name: /Version 1/ })).toHaveAttribute('href', '/seller/listings/x/legal/versions/21');
        expect(screen.getByText(/virus checked/)).toBeInTheDocument();
    });

    it('uploads a document against an item and marks optional items not needed', () => {
        render(<Legal {...props()} />);

        fireEvent.click(screen.getAllByRole('button', { name: 'Upload' })[1]);
        const file = new File(['%PDF'], 'contract.pdf', { type: 'application/pdf' });
        fireEvent.change(screen.getByLabelText(/File \(PDF, Word/), { target: { files: [file] } });
        fireEvent.click(screen.getByRole('button', { name: 'Save to the vault' }));
        expect(post).toHaveBeenCalledWith(
            '/seller/listings/x/legal/documents',
            expect.objectContaining({ forceFormData: true }),
            expect.objectContaining({ item: 1, kind: 'contract', file }),
        );

        fireEvent.click(screen.getByRole('button', { name: 'Not needed' }));
        fireEvent.change(screen.getByLabelText("Why isn't it needed?"), { target: { value: 'No pool' } });
        fireEvent.click(screen.getByRole('button', { name: 'Save' }));
        expect(put).toHaveBeenCalledWith('/seller/listings/x/legal/items/2', expect.anything(), { status: 'not_applicable', reason: 'No pool' });

        fireEvent.click(screen.getAllByRole('button', { name: 'Ordered, waiting for it' })[0]);
        expect(routerPut).toHaveBeenCalledWith('/seller/listings/x/legal/items/3', { status: 'ordered' }, expect.anything());
    });

    it('lets a principal record why a listing goes ahead without an item', () => {
        render(<Legal {...props({ area: 'agency', base: '/agency/listings/x/legal', items: [item({ can_override: true })] })} />);

        fireEvent.click(screen.getByRole('button', { name: 'Let it through' }));
        fireEvent.change(screen.getByLabelText(/Why can this listing go ahead/), { target: { value: 'Off-market sale, contract with the buyer.' } });
        fireEvent.click(screen.getAllByRole('button', { name: 'Let it through' })[1]);
        expect(post).toHaveBeenCalledWith('/agency/listings/x/legal/items/1/override', expect.anything(), {
            override_reason: 'Off-market sale, contract with the buyer.',
        });
    });

    it('shares documents with a buyer and shows what they did with them', () => {
        render(<Legal {...props()} />);

        expect(screen.getByRole('option', { name: 'Cal Buyer (no mobile number)' })).toBeDisabled();
        expect(screen.getByText(/Cal Buyer \(no mobile\)/)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Disclosure record for Bea Buyer/ })).toHaveAttribute(
            'href',
            '/seller/listings/x/legal/links/4/record.pdf',
        );
        expect(screen.getAllByText(/confirmed/).length).toBeGreaterThan(0);

        fireEvent.change(screen.getByLabelText('Buyer'), { target: { value: '7' } });
        fireEvent.click(screen.getAllByRole('checkbox', { name: 'Contract of sale' })[0]);
        fireEvent.click(screen.getByRole('button', { name: 'Share and email their link' }));
        expect(post).toHaveBeenCalledWith('/seller/listings/x/legal/share', expect.anything(), { contact_id: '7', documents: [9] });

        fireEvent.change(screen.getByLabelText('Who can have it'), { target: { value: 'buyers' } });
        expect(routerPut).toHaveBeenCalledWith('/seller/listings/x/legal/documents/9/sharing', { sharing: 'buyers' }, expect.anything());
    });

    it('shows the sale, its record and what the seller will receive', () => {
        render(
            <Legal
                {...props({
                    sale: {
                        id: 1,
                        show_price: false,
                        status: 'open',
                        status_label: 'Under contract',
                        active: true,
                        advice: { Price: '$1,250,000' },
                        milestones: [
                            {
                                key: 'contract_signed',
                                label: 'Contract signed by both sides',
                                due_at: null,
                                done_at: null,
                                done_by: null,
                                source: 'worked_out',
                                note: null,
                            },
                        ],
                    },
                    proceeds: {
                        inputs: {
                            commission_percent: 0,
                            marketing_cents: 0,
                            conveyancing_cents: 155000,
                            mortgage_cents: 0,
                            discharge_cents: 18273,
                            lender_fee_cents: 0,
                            adjustments_cents: 0,
                        },
                        price_cents: 125000000,
                        result: {
                            price_cents: 125000000,
                            lines: [{ label: 'Conveyancing', cents: -155000 }],
                            net_cents: 124845000,
                            paid_to_soldly_cents: 0,
                            withholding_cents: 18750000,
                            discharge_unknown: false,
                        },
                        agency: false,
                    },
                })}
            />,
        );

        expect(screen.getByRole('link', { name: /Whole sale record/ })).toHaveAttribute('href', '/seller/listings/x/legal/sale/record.zip');
        fireEvent.click(screen.getByRole('checkbox', { name: /Show the sold price/ }));
        expect(routerPut).toHaveBeenCalledWith('/seller/listings/x/legal/sale/show-price', { show: true }, expect.anything());
        expect(screen.getByText('$1,248,450')).toBeInTheDocument();
        expect(screen.getByText(/keep back \$187,500 \(15%\)/)).toBeInTheDocument();
        expect(screen.getByText(/never ask for your bank details/)).toBeInTheDocument();
        expect(screen.queryByLabelText(/Agent commission/)).not.toBeInTheDocument();
    });

    it('shows an item that was let through', () => {
        render(<Legal {...props({ items: [item({ overridden: { by: 'Pat', at: '2026-12-09T00:00:00Z', reason: 'Off-market sale.' } })] })} />);

        expect(screen.getByText(/Let through by Pat/)).toBeInTheDocument();
    });
});
