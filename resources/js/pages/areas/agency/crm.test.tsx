import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const router = vi.hoisted(() => ({ post: vi.fn(), put: vi.fn(), delete: vi.fn() }));

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router,
        usePage: () => ({
            url: '/agency/crm',
            props: {
                auth: { user: { name: 'Pat', email: 'p@x.test' } },
                currentAgency: { id: 1, name: 'Harbour', role: 'principal' },
                areas: [],
                errors: {},
                flash: { status: null },
            },
        }),
        useForm: <T,>(initial: T) => ({
            data: initial,
            setData: vi.fn(),
            post: vi.fn(),
            put: vi.fn(),
            reset: vi.fn(),
            processing: false,
            errors: {},
        }),
    };
});

import CrmPage, { type Connection, type CrmProps } from './crm';

const crms: CrmProps['crms'] = [
    {
        key: 'vaultre',
        label: 'VaultRE (MRI Vault CRM)',
        available: true,
        fields: [{ key: 'token', label: 'Access token', help: 'From VaultRE.', secret: true }],
        types: ['contact', 'listing', 'note'],
        per_office: false,
        paid_api: false,
        guide: null,
    },
    { key: 'eagle', label: 'MRI Eagle', available: false, fields: [], types: [], per_office: false, paid_api: false, guide: null },
];

const connection = (over: Partial<Connection> = {}): Connection => ({
    id: 7,
    crm: 'vaultre',
    label: 'VaultRE (MRI Vault CRM)',
    office: null,
    status: 'previewed',
    state: { tone: 'neutral', label: 'Not syncing yet' },
    account_name: 'Harbour Realty',
    types: ['contact', 'listing', 'note'],
    directions: { contact: 'both', listing: 'to_crm', note: 'both', activity: 'to_crm' },
    pushes: true,
    staff: [{ remote_id: 'u1', name: 'Amy Agent', email: 'amy@harbour.test', user_id: 3 }],
    preview: {
        counts: { new: 12, merge: 30, review: 2, out: 5, listings_in: 0 },
        reviews: [{ crm: 'Dee Fox', soldly: 'Dee Fox' }],
        at: '2026-12-10T00:00:00Z',
    },
    recheck: null,
    listing_loop: null,
    first_sync_at: null,
    undo_until: null,
    last_success_at: null,
    last_error: null,
    failed: 0,
    changes: [],
    conflicts: [],
    reviews: [],
    ...over,
});

const members = [{ id: 3, name: 'Amy Agent', email: 'amy@harbour.test' }];

describe('Your CRM', () => {
    it('lets an agency pick its CRM, with CRMs still waiting on access marked', () => {
        render(<CrmPage crms={crms} connections={[]} members={members} offices={[]} />);
        expect(screen.getByText('Available soon')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('radio', { name: /MRI Eagle/ }));
        expect(screen.getByText(/waiting for MRI Eagle to give SoldSolo access/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('radio', { name: /VaultRE/ }));
        expect(screen.getByLabelText(/Access token/)).toHaveAttribute('type', 'password');
    });

    it('shows Rex’s paid add-on and AgentBox’s ready-made email to Reapit support', () => {
        render(
            <CrmPage
                crms={[
                    { key: 'rex', label: 'Rex', available: true, fields: [], types: [], per_office: false, paid_api: true, guide: null },
                    {
                        key: 'agentbox',
                        label: 'AgentBox (Reapit Sales)',
                        available: true,
                        fields: [],
                        types: [],
                        per_office: true,
                        paid_api: false,
                        guide: 'To: support@reapit.com.au',
                    },
                ]}
                connections={[]}
                members={members}
                offices={[{ id: 2, name: 'Manly' }]}
            />,
        );
        fireEvent.click(screen.getByRole('radio', { name: /Rex/ }));
        expect(screen.getByText(/charges agencies for API access/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('radio', { name: /AgentBox/ }));
        expect(screen.getByText('To: support@reapit.com.au')).toBeInTheDocument();
        expect(screen.getByLabelText('Office')).toBeInTheDocument();
    });

    it('asks whether Eagle or SoldSolo sends off-market listings to Listing Loop', () => {
        render(
            <CrmPage
                crms={crms}
                connections={[connection({ crm: 'eagle', label: 'MRI Eagle', listing_loop: 'unset' })]}
                members={members}
                offices={[]}
            />,
        );
        fireEvent.click(screen.getByLabelText('Eagle sends them'));
        expect(router.put).toHaveBeenCalledWith('/agency/crm/7/directions', { directions: { listing_loop: 'eagle' } }, { preserveScroll: true });
    });

    it('previews the first sync in plain words and starts it', () => {
        render(<CrmPage crms={crms} connections={[connection()]} members={members} offices={[]} />);
        expect(screen.getByText(/contacts will come into SoldSolo/)).toHaveTextContent(
            '12 contacts will come into SoldSolo. 30 look like people you already have',
        );
        expect(screen.getByText(/Dee Fox in VaultRE/)).toBeInTheDocument();
        expect(screen.getByLabelText('Listings')).toHaveValue('to_crm');
        fireEvent.click(screen.getByRole('button', { name: 'Start the first sync' }));
        expect(router.post).toHaveBeenCalledWith('/agency/crm/7/start', {}, { preserveScroll: true });
    });

    it('shows health, clashes, decisions and failed changes with a way to fix each', () => {
        render(
            <CrmPage
                crms={crms}
                connections={[
                    connection({
                        status: 'failing',
                        state: { tone: 'bad', label: 'Needs attention' },
                        first_sync_at: '2026-12-09T00:00:00Z',
                        last_error: 'VaultRE is busy; trying again shortly.',
                        conflicts: [
                            {
                                id: 4,
                                field: 'email',
                                record: 'Bea Lee',
                                soldly: 'bea@new.test',
                                crm: 'bea@crm.test',
                                kept: 'remote',
                                at: '2026-12-10T00:00:00Z',
                            },
                        ],
                        reviews: [{ id: 9, kind: 'match', side: null, summary: 'Dee Fox may be the same person.', at: '2026-12-10T00:00:00Z' }],
                        changes: [
                            {
                                id: 5,
                                at: '2026-12-10T00:00:00Z',
                                direction: 'out',
                                label: 'Contact: Cal',
                                result: 'failed',
                                message: 'VaultRE refused it: mobile is too short.',
                                fix_url: '/agency/contacts/2',
                                can_retry: true,
                            },
                        ],
                    }),
                ]}
                members={members}
                offices={[]}
            />,
        );
        expect(screen.getByText('Needs attention')).toBeInTheDocument();
        expect(screen.getByText('VaultRE is busy; trying again shortly.')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Use “bea@new.test”' }));
        expect(router.post).toHaveBeenCalledWith('/agency/crm/conflicts/4/swap', {}, { preserveScroll: true });
        fireEvent.click(screen.getByRole('button', { name: 'Same person: merge' }));
        expect(router.post).toHaveBeenCalledWith('/agency/crm/reviews/9', { outcome: 'merged' }, { preserveScroll: true });
        expect(screen.getByRole('link', { name: 'Fix it' })).toHaveAttribute('href', '/agency/contacts/2');
        fireEvent.click(screen.getByRole('button', { name: 'Send again' }));
        expect(router.post).toHaveBeenCalledWith('/agency/crm/changes/5/retry', {}, { preserveScroll: true });
    });
});
