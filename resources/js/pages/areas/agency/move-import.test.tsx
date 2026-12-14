import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const routerPost = vi.fn();
const routerPut = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { post: (...a: unknown[]) => routerPost(...a), put: (...a: unknown[]) => routerPut(...a), reload: vi.fn() },
        usePage: () => ({
            url: '/agency/move/import',
            props: {
                auth: { user: { name: 'Wes', email: 'wes@example.com' } },
                currentAgency: { id: 1, name: 'Bay Realty', role: 'principal' },
                areas: [],
                errors: {},
                flash: { status: null },
            },
        }),
    };
});

import MoveImport, { type MoveImportProps } from './move-import';

const base: MoveImportProps = {
    vendors: [
        { key: 'rex', label: 'Rex', guide: ['Contacts: export them all as CSV or Excel.'], checked: true },
        { key: 'eagle', label: 'MRI Eagle', guide: ['Contacts: export them all as CSV or Excel.'], checked: false },
    ],
    request_email: { subject: 'Bay Realty: full data export', body: 'Hello' },
    import: null,
    team: [{ id: 7, name: 'Sam Agent' }],
    keep: '__keep',
};

type Data = NonNullable<MoveImportProps['import']>;

const preview = (over: Partial<Data['preview']> = {}, files?: Data['files']): MoveImportProps => ({
    ...base,
    import: {
        id: 5,
        vendor: 'eagle',
        vendor_label: 'MRI Eagle',
        files: files ?? [
            {
                name: 'contacts.csv',
                kind: 'contacts',
                format: 'csv',
                problem: null,
                rows: 3,
                map: { Email: 'email', Ph: null },
                status: { Email: 'confirm', Ph: 'unmatched' },
                reasons: { Email: '1 of 3 values here is not an email address.' },
                columns: [
                    { header: 'Email', hint: 'email addresses', samples: ['jane@example.com'] },
                    { header: 'Ph', hint: 'mobile numbers', samples: ['0412 345 678'] },
                ],
                date_order: 'none',
                choices: [
                    { value: 'email', label: 'Email' },
                    { value: 'mobile', label: 'Mobile' },
                ],
            },
        ],
        preview: {
            contacts: { rows: 3, new: 2, merge: 0, skip: 1, marketing: 1, sample: [], changes: [] },
            listings: null,
            notes: null,
            agents: [],
            agent_map: {},
            check: [{ type: 'confirm', file: 0, message: 'Please confirm 2 columns in contacts.csv.' }],
            ready: false,
            ...over,
        },
        status: 'preview',
        progress: 0,
        summary: null,
        listings: null,
        can_undo: false,
        undo_until: null,
    },
});

describe('Bring your data', () => {
    beforeEach(() => {
        routerPost.mockReset();
        routerPut.mockReset();
    });

    it('starts with where you are coming from, and says when a system is not checked yet', () => {
        render(<MoveImport {...base} />);
        fireEvent.click(screen.getByRole('button', { name: 'MRI Eagle' }));
        expect(screen.getByRole('button', { name: 'MRI Eagle' })).toHaveAttribute('aria-pressed', 'true');
        expect(screen.getByText(/we’ll show you each column to confirm/)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Read my files' })).toBeDisabled();
    });

    it('accounts for every row and holds the import until each check is answered', () => {
        render(<MoveImport {...preview()} />);
        expect(screen.getByText(/3 rows: 2 new, 0 merged with ones you have, 1 left out/)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Bring it all in' })).toBeDisabled();
        expect(screen.getAllByText('1 of 3 values here is not an email address.').length).toBeGreaterThan(0);

        fireEvent.click(screen.getAllByRole('button', { name: 'These are right' })[0]);
        expect(routerPost).toHaveBeenCalledWith('/agency/move/import/5/files/0/confirm', {}, { preserveScroll: true });
    });

    it('lets the agency say what a column holds', () => {
        render(<MoveImport {...preview()} />);
        fireEvent.change(screen.getAllByLabelText('What "Ph" holds')[0], { target: { value: 'mobile' } });
        fireEvent.click(screen.getByRole('button', { name: 'Save 1 change' }));
        expect(routerPut).toHaveBeenCalledWith('/agency/move/import/5/files/0/columns', { map: { Ph: 'mobile' } }, { preserveScroll: true });
    });

    it('asks how dates are written when they could be read two ways', () => {
        render(
            <MoveImport
                {...preview({ check: [{ type: 'dates', file: 0, message: 'Dates in contacts.csv could be read two ways. How are they written?' }] })}
            />,
        );
        fireEvent.click(screen.getByRole('button', { name: 'Month first: 3/2 is 2 March' }));
        expect(routerPut).toHaveBeenCalledWith('/agency/move/import/5/files/0/dates', { order: 'mdy' }, { preserveScroll: true });
    });

    it('brings it in with one press once everything is answered', () => {
        render(<MoveImport {...preview({ check: [], ready: true })} />);
        fireEvent.click(screen.getByRole('button', { name: 'Bring it all in' }));
        expect(routerPost).toHaveBeenCalledWith('/agency/move/import/5/start', {}, { preserveScroll: true });
    });

    it('shows the check against the file afterwards, with undo', () => {
        const props = preview({ check: [], ready: true });
        const data = props.import as Data;
        render(
            <MoveImport
                {...props}
                import={{
                    ...data,
                    status: 'done',
                    progress: 100,
                    can_undo: true,
                    undo_until: '2026-12-21T00:00:00+00:00',
                    summary: {
                        contacts_created: 2,
                        contacts_updated: 0,
                        consents: 1,
                        notes: 0,
                        invite_problems: [],
                        verified: {
                            contacts: { checked: 2, matched: 2, merged: 0, differences: [] },
                            listings: { checked: 0, matched: 0, differences: [] },
                            notes: { expected: 0, found: 0 },
                            at: '2026-12-14T00:00:00+00:00',
                        },
                    },
                }}
            />,
        );
        expect(screen.getByText(/2 of 2 new contacts match your file exactly/)).toBeInTheDocument();
        expect(screen.getByRole('progressbar', { name: 'Import progress' })).toHaveAttribute('aria-valuenow', '100');
        expect(screen.getByRole('button', { name: 'Undo all of it' })).toBeInTheDocument();
    });
});
