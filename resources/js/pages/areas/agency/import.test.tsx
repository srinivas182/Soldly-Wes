import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const routerPost = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { post: (...a: unknown[]) => routerPost(...a), delete: vi.fn() },
        usePage: () => ({
            url: '/agency/import',
            props: {
                auth: { user: { name: 'Pat', email: 'pat@example.com' } },
                currentAgency: { id: 1, name: 'Harbour Realty', role: 'principal' },
                areas: [],
                errors: {},
                flash: { status: null },
            },
        }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                setData: (k: keyof T, v: unknown) => setState((d) => ({ ...d, [k]: v })),
                post: vi.fn(),
                reset: vi.fn(),
                processing: false,
                errors: {},
            };
        },
    };
});

import Import, { type ImportPreview } from './import';

const preview: ImportPreview = {
    id: 4,
    source: 'listings.xml',
    rows: [
        { unique_id: 'OLD-1', address: '12 Harbour St, Manly NSW 2095', type: 'sale', action: 'new', reason: null, photos: 3, agent: 'Sam Agent' },
        {
            unique_id: 'OLD-4',
            address: 'Manly NSW 2095',
            type: 'sale',
            action: 'skip',
            reason: 'Not for sale or rent now (sold)',
            photos: 0,
            agent: null,
        },
    ],
    agents: [
        { key: 'sam@harbour.com.au', name: 'Sam Agent', email: 'sam@harbour.com.au', match: 7 },
        { key: 'pat@oldagency.com.au', name: 'Pat Former', email: 'pat@oldagency.com.au', match: null },
    ],
    counts: { new: 1, update: 0, skip: 1 },
};

describe('Switch to SoldSolo', () => {
    it('asks for a file or feed address first', () => {
        render(<Import preview={null} team={[]} history={[]} />);
        expect(screen.getByRole('button', { name: 'Check the file' })).toBeDisabled();
        expect(screen.getByLabelText('Or the feed address')).toBeInTheDocument();
    });

    it('shows the dry run and imports with the chosen agents', () => {
        render(
            <Import
                preview={preview}
                team={[
                    { id: 7, name: 'Sam Agent' },
                    { id: 8, name: 'Kim Principal' },
                ]}
                history={[]}
            />,
        );
        expect(screen.getByText('Not for sale or rent now (sold)')).toBeInTheDocument();
        fireEvent.change(screen.getByLabelText(/Pat Former/), { target: { value: '8' } });
        fireEvent.click(screen.getByRole('button', { name: 'Import 1 listings' }));
        expect(routerPost).toHaveBeenCalledWith(
            '/agency/import/4/run',
            { agents: { 'sam@harbour.com.au': 7, 'pat@oldagency.com.au': 8 } },
            { preserveScroll: true },
        );
    });

    it('can invite an agent who is not on the team yet (Sprint 34.1)', () => {
        render(<Import preview={preview} team={[{ id: 7, name: 'Sam Agent' }]} history={[]} />);
        fireEvent.change(screen.getByLabelText(/Pat Former/), { target: { value: 'invite' } });
        fireEvent.click(screen.getByRole('button', { name: 'Import 1 listings' }));
        expect(routerPost).toHaveBeenLastCalledWith(
            '/agency/import/4/run',
            { agents: { 'sam@harbour.com.au': 7, 'pat@oldagency.com.au': 'invite' } },
            { preserveScroll: true },
        );
    });

    it('offers sold history on the upload, switched on', () => {
        render(<Import preview={null} team={[]} history={[]} />);
        expect(screen.getByRole('checkbox', { name: /Bring sold and leased listings as history/ })).toBeChecked();
    });

    it('lists earlier imports with photo progress and undo', () => {
        render(
            <Import
                preview={null}
                team={[]}
                history={[
                    {
                        id: 3,
                        source: 'old.xml',
                        status: 'done',
                        summary: { created: 3, updated: 0, skipped: 1, photos: 4 },
                        photos: { expected: 4, done: 2, failed: 2 },
                        at: '2026-12-09T01:00:00Z',
                        can_undo: true,
                        undo_until: '2026-12-16T01:00:00Z',
                    },
                ]}
            />,
        );
        expect(screen.getByText(/photos 2 of 4, 2 could not be copied/)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: /Undo/ })).toBeInTheDocument();
    });
});
