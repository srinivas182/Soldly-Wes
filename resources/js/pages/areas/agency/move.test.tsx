import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const routerPost = vi.fn();
const routerPut = vi.fn();
const formPut = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { post: (...a: unknown[]) => routerPost(...a), put: (...a: unknown[]) => routerPut(...a) },
        usePage: () => ({
            url: '/agency/move',
            props: {
                auth: { user: { name: 'Wes', email: 'wes@example.com' } },
                currentAgency: { id: 1, name: 'Real Estate Geelong', role: 'principal' },
                areas: [],
                errors: {},
                flash: { status: null },
            },
        }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return { data, setData: (k: keyof T, v: unknown) => setState((d) => ({ ...d, [k]: v })), put: formPut, processing: false, errors: {} };
        },
    };
});

import Move, { type MoveProps } from './move';

const base: MoveProps = {
    move: null,
    progress: {
        steps: { source: false, team: false, listings: false, contacts: false, live: false, switch: false },
        done: 0,
        total: 6,
        counts: { members: 2, invited: 0, waiting: 0, live: 0, history: 0, contacts: 0, contact_imports: 0 },
        crm: null,
        days_left: null,
    },
    sources: [
        { key: 'vaultre', label: 'MRI Vault CRM (VaultRE)', api: true },
        { key: 'other', label: 'Another system', api: false },
    ],
    checklist: [
        { key: 'portals', label: 'Portals now get your listings from Soldly' },
        { key: 'cancelled', label: 'The old system is cancelled' },
    ],
    waiting: [],
    request_email: null,
};

const moving: MoveProps = {
    ...base,
    move: {
        source: 'vaultre',
        source_name: null,
        label: 'MRI Vault CRM (VaultRE)',
        ends_on: '2026-12-19',
        status: 'moving',
        checklist: { portals: '2026-12-14T00:00:00Z' },
        went_live_at: null,
        report: {
            at: '2026-12-14T00:00:00Z',
            live: 3,
            held: [{ id: 9, address: '3 Hill Rd, Belmont', reasons: ['Required details: Missing: description'] }],
        },
    },
    progress: {
        ...base.progress,
        steps: { ...base.progress.steps, source: true },
        done: 1,
        counts: { ...base.progress.counts, waiting: 2, history: 14 },
        crm: { id: 1, status: 'active', sending: true },
        days_left: 5,
    },
    waiting: [
        { id: 9, address: '3 Hill Rd, Belmont' },
        { id: 10, address: '5 Ocean St, Bondi' },
    ],
    request_email: { subject: 'Real Estate Geelong: full data export', body: 'Hello,' },
};

describe('Move to SoldSolo', () => {
    beforeEach(() => {
        routerPost.mockClear();
        routerPut.mockClear();
        vi.spyOn(window, 'confirm').mockReturnValue(true);
    });

    it('starts with where you are moving from', () => {
        render(<Move {...base} />);
        fireEvent.change(screen.getByLabelText('Old system'), { target: { value: 'other' } });
        expect(screen.getByLabelText('Its name')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Start the move' }));
        expect(formPut).toHaveBeenCalledWith('/agency/move', { preserveScroll: true });
        expect(screen.queryByText(/Go live together/)).not.toBeInTheDocument();
    });

    it('shows progress, the request email, the old CRM and going live', () => {
        render(<Move {...moving} />);
        expect(screen.getByText('1 of 6 steps done')).toBeInTheDocument();
        expect(screen.getByText(/5 days until your old system ends/)).toBeInTheDocument();
        expect(screen.getByText(/full data export/)).toBeInTheDocument();
        expect(screen.getByText(/14 sold history/)).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: 'Stop sending to MRI Vault CRM (VaultRE)' }));
        expect(routerPost).toHaveBeenCalledWith('/agency/move/stop-sending', {}, { preserveScroll: true });

        fireEvent.change(screen.getByLabelText(/State documents already held/), { target: { value: 'Held at the office.' } });
        fireEvent.click(screen.getByRole('button', { name: 'Go live with 2 listings' }));
        expect(routerPost).toHaveBeenCalledWith('/agency/move/go-live', { documents_note: 'Held at the office.' }, { preserveScroll: true });
        expect(screen.getByRole('link', { name: '3 Hill Rd, Belmont' })).toHaveAttribute('href', '/agency/listings/9/edit');
    });

    it('ticks the switch-over checklist', () => {
        render(<Move {...moving} />);
        expect(screen.getByRole('checkbox', { name: /Portals now get/ })).toBeChecked();
        fireEvent.click(screen.getByRole('checkbox', { name: /The old system is cancelled/ }));
        expect(routerPut).toHaveBeenCalledWith('/agency/move/checklist', { item: 'cancelled', done: true }, { preserveScroll: true });
    });
});
